<?php

declare(strict_types=1);

namespace App\Plugin;

/**
 * Offer Studio selection: which designs, offer texts and artwork the PopUp plugin rotates.
 *
 * The studio only changes what PopUp looks like. Timing, behaviour checks, campaign opt-in and
 * the click destination (the site's own CTA) stay with PopUp; see FixedPopups for the built-in set.
 */
final class StudioSet
{
    public const SET_ID = 'studio';

    /** @var array<string, mixed>|null Library files are immutable at runtime; cache across worker requests. */
    private static ?array $catalog = null;

    /** @return array<string, mixed> */
    public static function catalog(): array
    {
        if (self::$catalog === null) {
            $catalog = Rotation::catalog();
            unset($catalog['locales']);
            self::$catalog = $catalog;
        }
        return self::$catalog;
    }

    /**
     * Offers that may be shown: free spins, percentages, or money with a verified USD amount.
     * @return array<string, array<string, mixed>>
     */
    public static function usableOffers(): array
    {
        $usable = [];
        foreach (self::catalog()['offers'] as $offer) {
            if (($offer['category'] ?? '') !== 'casino') continue;
            $type = $offer['valueType'] ?? 'money';
            if (in_array($type, ['spins', 'percentage'], true) || isset($offer['verifiedAmounts']['USD'])) $usable[$offer['id']] = $offer;
        }
        return $usable;
    }

    /**
     * Selection that reproduces the built-in PopUp look; used until the studio saves its own.
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return ['layouts' => ['split', 'choice', 'chest'], 'offers' => array_keys(self::usableOffers()),
            'art' => ['source-1', 'source-2', 'source-4'], 'count' => 3, 'backdrop' => ['opacity' => 55, 'blur' => 6]];
    }

    /**
     * @param array<array-key, mixed> $input
     * @return array{layouts: list<string>, offers: list<string>, art: list<string>, count: int, backdrop: array{opacity: int, blur: int}}
     */
    public static function validate(array $input): array
    {
        $catalog = self::catalog();
        $layouts = self::ids($input['layouts'] ?? null, array_column($catalog['templates'], 'id'), 1, 'Choose at least one design');
        $offers = self::ids($input['offers'] ?? null, array_keys(self::usableOffers()), 2, 'Choose at least two offer texts');
        $art = self::ids($input['art'] ?? null, array_map(fn($a) => pathinfo($a['file'], PATHINFO_FILENAME), $catalog['art']), 1, 'Choose at least one image');
        $count = self::integer($input['count'] ?? 3, 2, 3);
        if ($count > count($offers)) throw new \InvalidArgumentException('Not enough offer texts for the number of offers per window');
        $backdrop = is_array($input['backdrop'] ?? null) ? $input['backdrop'] : [];
        return ['layouts' => $layouts, 'offers' => $offers, 'art' => $art, 'count' => $count,
            'backdrop' => ['opacity' => self::integer($backdrop['opacity'] ?? 55, 0, 95), 'blur' => self::integer($backdrop['blur'] ?? 6, 0, 24)]];
    }

    /**
     * Runtime rotation in the same shape as FixedPopups::rotation(), consumed unchanged by plugins/rotation.js.
     * @param array{layouts: list<string>, offers: list<string>, art: list<string>, count: int, backdrop: array{opacity: int, blur: int}} $set
     * @return array<string, mixed>
     */
    public static function rotation(array $set, int $delay = 8, bool $behaviorRequired = true): array
    {
        $templates = array_column(self::catalog()['templates'], 'format', 'id');
        $usable = self::usableOffers();
        $amounts = [];
        foreach ($set['offers'] as $id) if (isset($usable[$id]['verifiedAmounts']['USD'])) $amounts[$id] = $usable[$id]['verifiedAmounts'];
        $formats = array_values(array_unique(array_map(fn($layout) => Rotation::format($templates[$layout]), $set['layouts'])));
        return ['behaviorRequired' => $behaviorRequired, 'sets' => [[
            'id' => self::SET_ID, 'name' => 'Offer Studio', 'enabled' => true, 'mode' => 'auto', 'destinationPolicy' => 'site',
            'count' => $set['count'], 'delay' => max(1, min(300, $delay)), 'repeatDelay' => 60, 'maxShows' => 3,
            'formats' => $formats, 'layouts' => $set['layouts'], 'offers' => $set['offers'], 'art' => $set['art'],
            'compositions' => [], 'amounts' => $amounts, 'lockedArt' => [],
            'backdrop' => ['enabled' => true, 'blockClicks' => true] + $set['backdrop'],
        ]]];
    }

    /**
     * @param list<string> $allowed
     * @return list<string>
     */
    private static function ids(mixed $values, array $allowed, int $min, string $message): array
    {
        if (!is_array($values) || !array_is_list($values) || count($values) < $min) throw new \InvalidArgumentException($message);
        foreach ($values as $value) if (!is_string($value) || !in_array($value, $allowed, true)) throw new \InvalidArgumentException('Unknown library item');
        if (count(array_unique($values)) !== count($values)) throw new \InvalidArgumentException('Duplicate library item');
        return $values;
    }

    private static function integer(mixed $value, int $min, int $max): int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT);
        if ($int === false || $int < $min || $int > $max) throw new \InvalidArgumentException("Expected integer {$min}–{$max}");
        return $int;
    }
}
