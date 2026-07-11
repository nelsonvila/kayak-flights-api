<?php

declare(strict_types=1);

namespace App\Flights\Kayak;

use App\Flights\DTO\Airport;
use App\Flights\DTO\Carrier;
use App\Flights\DTO\Flight;
use App\Flights\DTO\FlightSearchCriteria;
use App\Flights\Exceptions\FlightParsingException;
use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;

final class KayakFlightParser
{
    public function parse(string $html, ?FlightSearchCriteria $criteria = null): array
    {
        if ($this->looksBlocked($html)) {
            throw new FlightParsingException('Kayak returned a blocked or challenge page.');
        }

        $flights = $this->parseEmbeddedJson($html, $criteria);
        if ($flights === []) {
            $flights = $this->parseVisibleHtml($html, $criteria);
        }

        $unique = [];
        foreach ($flights as $flight) {
            $key = md5(json_encode($flight->toArray(), JSON_THROW_ON_ERROR));
            $unique[$key] = $flight;
        }

        if ($unique === []) {
            throw new FlightParsingException;
        }

        return array_values($unique);
    }

    public function durationToMinutes(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        preg_match('/(?:(\d+)\s*h)?\s*(?:(\d+)\s*m)?/i', $value, $matches);
        $hours = isset($matches[1]) ? (int) $matches[1] : 0;
        $minutes = isset($matches[2]) ? (int) $matches[2] : 0;

        return $hours === 0 && $minutes === 0 ? null : ($hours * 60) + $minutes;
    }

    public function stopCount(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim($value));
        if (in_array($normalized, ['direct', 'nonstop', 'non-stop', 'sin escalas'], true)) {
            return 0;
        }

        if (preg_match('/(\d+)/', $normalized, $matches) === 1) {
            return (int) $matches[1];
        }

        return null;
    }

    private function parseEmbeddedJson(string $html, ?FlightSearchCriteria $criteria): array
    {
        $jsonBlocks = [];
        if (preg_match_all('/<script[^>]+type=["\']application\/json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            $jsonBlocks = array_merge($jsonBlocks, $matches[1]);
        }
        if (preg_match_all('/<script[^>]*>(.*?)<\/script>/is', $html, $matches)) {
            foreach ($matches[1] as $script) {
                if (str_contains($script, '"flights"')) {
                    $jsonBlocks[] = trim($script);
                }
            }
        }

        foreach ($jsonBlocks as $block) {
            $decoded = json_decode(html_entity_decode($block), true);
            if (! is_array($decoded)) {
                continue;
            }

            $rows = $decoded['flights'] ?? data_get($decoded, 'props.pageProps.flights') ?? [];
            if (is_array($rows) && $rows !== []) {
                return $this->rowsToFlights($rows, $criteria);
            }
        }

        return [];
    }

    private function parseVisibleHtml(string $html, ?FlightSearchCriteria $criteria): array
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html);
        libxml_clear_errors();

        if (! $loaded) {
            throw new FlightParsingException('Invalid HTML returned by Kayak.');
        }

        $xpath = new DOMXPath($document);
        $nodes = $xpath->query('//*[@data-flight-result]');
        $rows = [];

        foreach ($nodes ?: [] as $node) {
            $read = fn (string $name): ?string => $node->attributes?->getNamedItem('data-'.$name)?->nodeValue ?: null;
            $rows[] = [
                'price' => $read('price'),
                'currency' => $read('currency'),
                'origin' => $read('origin'),
                'destination' => $read('destination'),
                'departure' => $read('departure'),
                'arrival' => $read('arrival'),
                'duration' => $read('duration'),
                'stops' => $read('stops'),
                'flightNumber' => $read('flight-number'),
                'marketingCarrier' => ['code' => $read('carrier-code'), 'name' => $read('carrier-name')],
                'operatingCarrier' => ['code' => $read('operating-carrier-code'), 'name' => $read('operating-carrier-name')],
            ];
        }

        foreach ($this->currentKayakResultNodes($document) as $node) {
            $row = $this->currentKayakNodeToRow($node);
            if ($row !== null) {
                $rows[] = $row;
            }
        }

        return $this->rowsToFlights($rows, $criteria);
    }

    /**
     * Kayak uses generated class names, but these containers have stayed stable
     * enough to parse current rendered result cards without depending on JS state.
     *
     * @return array<int, DOMElement>
     */
    private function currentKayakResultNodes(DOMDocument $document): array
    {
        $nodes = [];
        foreach ($document->getElementsByTagName('div') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $class = $node->getAttribute('class');
            if (! $this->hasClass($node, 'nrc6') || str_contains($class, 'sponsored')) {
                continue;
            }

            $nodes[] = $node;
        }

        return $nodes;
    }

    private function currentKayakNodeToRow(DOMElement $node): ?array
    {
        $leg = $this->firstDescendantByClass($node, 'hJSA-item');
        if ($leg === null) {
            return null;
        }

        $priceText = $this->firstTextByClass($node, 'e2GB-price-text');
        $route = $this->firstTextByClass($leg, 'EFvI');
        if ($priceText === null || $route === null || preg_match('/([A-Z]{3})\s*-\s*([A-Z]{3})/', $route, $routeMatches) !== 1) {
            return null;
        }

        $carrierName = $this->carrierNameFromLeg($leg);
        $timeRange = $this->timeRangeFromLeg($leg);

        return [
            'price' => $priceText,
            'currency' => $this->currencyFromPrice($priceText),
            'origin' => $routeMatches[1],
            'destination' => $routeMatches[2],
            'departure' => null,
            'arrival' => null,
            'departureTime' => $timeRange['departure'] ?? null,
            'arrivalTime' => $timeRange['arrival'] ?? null,
            'duration' => $this->durationFromLeg($leg),
            'stops' => $this->firstTextByClass($leg, 'JWEO'),
            'flightNumber' => null,
            'marketingCarrier' => ['code' => null, 'name' => $carrierName],
            'operatingCarrier' => ['code' => null, 'name' => $carrierName],
        ];
    }

    private function carrierNameFromLeg(DOMElement $leg): ?string
    {
        $times = $this->firstDescendantByClass($leg, 'VY2U');
        if ($times === null) {
            return null;
        }

        foreach ($times->getElementsByTagName('div') as $node) {
            if ($this->hasClass($node, 'c_cgF')) {
                return $this->cleanText($node->textContent);
            }
        }

        return null;
    }

    /**
     * Current Kayak cards expose only local times, so the searched date is
     * applied later when building the normalized response.
     */
    private function timeRangeFromLeg(DOMElement $leg): ?array
    {
        $times = $this->firstDescendantByClass($leg, 'VY2U');
        if ($times === null) {
            return null;
        }

        foreach ($times->getElementsByTagName('div') as $node) {
            if (! $this->hasClass($node, 'vmXl') || ! $this->hasClass($node, 'vmXl-mod-variant-large')) {
                continue;
            }

            $spanTimes = [];
            foreach ($node->getElementsByTagName('span') as $span) {
                $spanText = strtolower($this->cleanText($span->textContent) ?? '');
                if (preg_match('/^\d{1,2}:\d{2}\s*[ap]m$/', $spanText) === 1) {
                    $spanTimes[] = $spanText;
                }
            }

            if (count($spanTimes) >= 2) {
                return [
                    'departure' => $spanTimes[0],
                    'arrival' => $spanTimes[1],
                ];
            }

            $text = strtolower($this->cleanText($node->textContent) ?? '');
            if (preg_match('/(\d{1,2}:\d{2})\s*([ap]m)\s*[-–]\s*(\d{1,2}:\d{2})\s*([ap]m)/', $text, $matches) !== 1) {
                return null;
            }

            return [
                'departure' => $matches[1].' '.$matches[2],
                'arrival' => $matches[3].' '.$matches[4],
            ];
        }

        return null;
    }

    private function durationFromLeg(DOMElement $leg): ?string
    {
        $duration = $this->firstDescendantByClass($leg, 'xdW8');
        if ($duration === null) {
            return null;
        }

        foreach ($duration->getElementsByTagName('div') as $node) {
            if ($this->hasClass($node, 'vmXl')) {
                return $this->cleanText($node->textContent);
            }
        }

        return null;
    }

    private function firstTextByClass(DOMElement $root, string $class): ?string
    {
        $node = $this->firstDescendantByClass($root, $class);

        return $node instanceof DOMElement ? $this->cleanText($node->textContent) : null;
    }

    private function firstDescendantByClass(DOMElement $root, string $class): ?DOMElement
    {
        foreach ($root->getElementsByTagName('*') as $node) {
            if ($node instanceof DOMElement && $this->hasClass($node, $class)) {
                return $node;
            }
        }

        return null;
    }

    private function hasClass(DOMElement $node, string $class): bool
    {
        return preg_match('/(^|\s)'.preg_quote($class, '/').'(\s|$)/', $node->getAttribute('class')) === 1;
    }

    private function cleanText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        return $text === '' ? null : $text;
    }

    private function currencyFromPrice(string $value): ?string
    {
        return match (true) {
            str_contains($value, '€') => 'EUR',
            str_contains($value, '£') => 'GBP',
            str_contains($value, '$') => 'USD',
            default => null,
        };
    }

    private function rowsToFlights(array $rows, ?FlightSearchCriteria $criteria = null): array
    {
        $flights = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $originCode = $this->code($row['origin'] ?? data_get($row, 'origin.code'));
            $destinationCode = $this->code($row['destination'] ?? data_get($row, 'destination.code'));
            if ($originCode === null || $destinationCode === null || $originCode === $destinationCode) {
                continue;
            }

            $departure = $this->date($row['departure'] ?? null);
            $arrival = $this->date($row['arrival'] ?? null);
            if ($departure === null || $arrival === null) {
                $date = $this->criteriaDateForRow($criteria, $originCode, $destinationCode);
                $derivedDeparture = $this->dateTimeFromParts($date, $row['departureTime'] ?? null);
                $derivedArrival = $this->dateTimeFromParts($date, $row['arrivalTime'] ?? null);

                if ($derivedDeparture !== null && $derivedArrival !== null && $derivedArrival < $derivedDeparture) {
                    $derivedArrival = $derivedArrival->modify('+1 day');
                }

                $departure ??= $derivedDeparture?->format('Y-m-d\TH:i:s');
                $arrival ??= $derivedArrival?->format('Y-m-d\TH:i:s');
            }

            $flights[] = new Flight(
                price: $this->price($row['price'] ?? null),
                currency: $this->currency($row['currency'] ?? 'USD'),
                origin: new Airport($originCode, $this->city($originCode)),
                destination: new Airport($destinationCode, $this->city($destinationCode)),
                departure: $departure,
                arrival: $arrival,
                durationInMinutes: isset($row['durationInMinutes']) ? (int) $row['durationInMinutes'] : $this->durationToMinutes($row['duration'] ?? null),
                stopCount: isset($row['stopCount']) ? (int) $row['stopCount'] : $this->stopCount($row['stops'] ?? null),
                flightNumber: $this->nullableString($row['flightNumber'] ?? null),
                marketingCarrier: $this->carrier($row['marketingCarrier'] ?? []),
                operatingCarrier: $this->carrier($row['operatingCarrier'] ?? ($row['marketingCarrier'] ?? [])),
            );
        }

        return $flights;
    }

    private function criteriaDateForRow(?FlightSearchCriteria $criteria, string $originCode, string $destinationCode): ?string
    {
        if ($criteria === null) {
            return null;
        }

        if ($originCode === $criteria->destination && $destinationCode === $criteria->origin) {
            return $criteria->returnDate;
        }

        return $criteria->departureDate;
    }

    private function dateTimeFromParts(?string $date, mixed $time): ?DateTimeImmutable
    {
        if (! is_string($date) || ! is_string($time) || trim($time) === '') {
            return null;
        }

        $dateTime = DateTimeImmutable::createFromFormat('Y-m-d g:i a', $date.' '.strtolower(trim($time)));

        return $dateTime instanceof DateTimeImmutable ? $dateTime : null;
    }

    private function looksBlocked(string $html): bool
    {
        return preg_match('/captcha|access denied|verify you are human|unusual traffic|challenge page/i', $html) === 1;
    }

    private function price(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $digits = preg_replace('/[^\d]/', '', (string) $value);

        return $digits === '' ? null : (int) $digits;
    }

    private function code(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['code'] ?? null;
        }

        $code = strtoupper((string) $value);

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : null;
    }

    private function currency(mixed $value): ?string
    {
        $currency = strtoupper((string) $value);

        return preg_match('/^[A-Z]{3}$/', $currency) === 1 ? $currency : null;
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $value) === 1 ? $value : null;
    }

    private function city(string $code): ?string
    {
        $city = config('flights.airports.'.$code);

        return is_string($city) ? $city : null;
    }

    private function carrier(mixed $value): Carrier
    {
        $carrier = is_array($value) ? $value : [];

        return new Carrier(
            code: $this->nullableString($carrier['code'] ?? null),
            name: $this->nullableString($carrier['name'] ?? null),
        );
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
