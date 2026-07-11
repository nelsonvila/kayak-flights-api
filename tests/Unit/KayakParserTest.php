<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Flights\DTO\FlightSearchCriteria;
use App\Flights\Exceptions\FlightParsingException;
use App\Flights\Kayak\KayakFlightParser;
use Tests\TestCase;

final class KayakParserTest extends TestCase
{
    public function test_parser_reads_visible_html(): void
    {
        $flights = $this->parser()->parse($this->fixture('kayak-valid.html'));

        $this->assertCount(1, $flights);
        $this->assertSame(71, $flights[0]->price);
        $this->assertSame(75, $flights[0]->durationInMinutes);
        $this->assertSame(0, $flights[0]->stopCount);
    }

    public function test_parser_reads_embedded_json(): void
    {
        $flights = $this->parser()->parse($this->fixture('kayak-embedded-json.html'));

        $this->assertCount(1, $flights);
        $this->assertSame('AE', $flights[0]->marketingCarrier->code);
    }

    public function test_parser_reads_current_kayak_result_card(): void
    {
        $flights = $this->parser()->parse(
            $this->fixture('kayak-current-card.html'),
            new FlightSearchCriteria('MAD', 'BCN', '2026-08-15', '2026-08-22'),
        );

        $this->assertCount(1, $flights);
        $this->assertSame(113, $flights[0]->price);
        $this->assertSame('USD', $flights[0]->currency);
        $this->assertSame('MAD', $flights[0]->origin->code);
        $this->assertSame('BCN', $flights[0]->destination->code);
        $this->assertSame('Barcelona', $flights[0]->destination->city);
        $this->assertSame('2026-08-15T11:25:00', $flights[0]->departure);
        $this->assertSame('2026-08-15T12:45:00', $flights[0]->arrival);
        $this->assertSame(80, $flights[0]->durationInMinutes);
        $this->assertSame(0, $flights[0]->stopCount);
        $this->assertSame('Iberia', $flights[0]->marketingCarrier->name);
    }

    public function test_duration_and_stops_helpers(): void
    {
        $parser = $this->parser();

        $this->assertSame(150, $parser->durationToMinutes('2h 30m'));
        $this->assertSame(0, $parser->stopCount('Direct'));
        $this->assertSame(2, $parser->stopCount('2 stops'));
    }

    public function test_blocked_and_empty_pages_throw(): void
    {
        $this->expectException(FlightParsingException::class);
        $this->parser()->parse($this->fixture('kayak-blocked.html'));
    }

    private function parser(): KayakFlightParser
    {
        return new KayakFlightParser;
    }

    private function fixture(string $name): string
    {
        return file_get_contents(base_path('tests/Fixtures/'.$name)) ?: '';
    }
}
