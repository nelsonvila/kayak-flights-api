<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class FlightSearchRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'origin' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', 'different:destination'],
            'destination' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'departure_date' => ['required', 'date_format:Y-m-d'],
            'return_date' => ['required', 'date_format:Y-m-d', 'after:departure_date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'origin' => strtoupper((string) $this->query('origin')),
            'destination' => strtoupper((string) $this->query('destination')),
        ]);
    }
}
