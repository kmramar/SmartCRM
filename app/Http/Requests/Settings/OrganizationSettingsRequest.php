<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrganizationSettingsRequest extends FormRequest
{
    /**
     * Maintained ISO 4217 allowlist. Arbitrary strings are rejected;
     * extending support means adding a code here deliberately.
     */
    public const SUPPORTED_CURRENCIES = [
        'INR', 'USD', 'EUR', 'GBP', 'AED', 'JPY', 'AUD', 'CAD', 'CHF',
        'CNY', 'SEK', 'NOK', 'DKK', 'NZD', 'SGD', 'HKD', 'KRW', 'TRY',
        'ZAR', 'BRL', 'MXN', 'IDR', 'THB', 'MYR', 'PHP', 'CZK', 'ILS', 'PLN',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', 'string', Rule::in(\DateTimeZone::listIdentifiers())],
            'default_currency' => [
                'nullable',
                'string',
                'size:3',
                Rule::in(self::SUPPORTED_CURRENCIES),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'timezone.in' => 'The selected timezone is not a supported PHP timezone identifier.',
            'default_currency.in' => 'The selected currency is not in the supported ISO 4217 list.',
        ];
    }
}
