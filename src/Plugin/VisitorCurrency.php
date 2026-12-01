<?php

declare(strict_types=1);

namespace App\Plugin;

final class VisitorCurrency
{
    public static function forCountry(?string $country): string
    {
        static $countries;
        if ($countries === null) {
            try {
                $data = json_decode((string)@file_get_contents(dirname(__DIR__, 2) . '/resources/plugins/country-currencies.json'), true, 16, JSON_THROW_ON_ERROR);
                $countries = is_array($data['countries'] ?? null) ? $data['countries'] : [];
            } catch (\JsonException) {
                $countries = [];
            }
        }
        return $countries[strtoupper($country ?? '')] ?? 'USD';
    }
}
