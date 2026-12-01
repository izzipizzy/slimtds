<?php

declare(strict_types=1);

namespace App\Plugin;

final class ConversionPlugin implements Plugin
{
    public function id(): string { return 'conversion'; }

    /** @return array<string,array<string,mixed>> */
    public static function defaultLocales(): array
    {
        try {
            $catalog = json_decode((string)@file_get_contents(dirname(__DIR__, 2) . '/resources/plugins/conversion-locales.json'), true, 32, JSON_THROW_ON_ERROR);
            if (is_array($catalog['locales'] ?? null) && isset($catalog['locales']['en'])) return $catalog['locales'];
        } catch (\JsonException) {
            // Keep settings editable even when a deployment omitted the catalog.
        }
        return ['en' => ['title' => 'Choose your offer', 'cta' => 'Choose offer', 'dismiss' => 'No thanks', 'close' => 'Close', 'details' => 'Offer terms apply.', 'offers' => [['label' => 'Your offer', 'value' => 'Describe the actual benefit', 'url' => 'https://example.com/replace-with-your-offer']]]];
    }

    /** @return array<string,mixed> */
    public function configuration(string $json): array
    {
        $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data)) throw new \InvalidArgumentException('Configuration must be an object');
        $delay = filter_var($data['delay'] ?? 8, FILTER_VALIDATE_INT);
        $count = filter_var($data['inlineCount'] ?? 3, FILTER_VALIDATE_INT);
        if ($delay === false || $delay < 1 || $delay > 300) throw new \InvalidArgumentException('Delay: 1–300 seconds');
        if ($count === false || $count < 3 || $count > 5) throw new \InvalidArgumentException('Inline placements: 3–5');
        $backdrop = $data['backdrop'] ?? [];
        if (!is_array($backdrop)) throw new \InvalidArgumentException('Backdrop must be an object');
        $opacity = filter_var($backdrop['opacity'] ?? 65, FILTER_VALIDATE_INT);
        $blur = filter_var($backdrop['blur'] ?? 6, FILTER_VALIDATE_INT);
        if ($opacity === false || $opacity < 0 || $opacity > 95) throw new \InvalidArgumentException('Backdrop opacity: 0–95');
        if ($blur === false || $blur < 0 || $blur > 24) throw new \InvalidArgumentException('Backdrop blur: 0–24 pixels');
        foreach (['enabled', 'blockClicks'] as $key) {
            if (isset($backdrop[$key]) && !is_bool($backdrop[$key])) throw new \InvalidArgumentException('Backdrop flags must be boolean');
        }
        $backdrop = ['enabled' => $backdrop['enabled'] ?? true, 'opacity' => $opacity, 'blur' => $blur, 'blockClicks' => $backdrop['blockClicks'] ?? true];
        $formats = $data['formats'] ?? ['popup', 'sticky', 'card', 'inline'];
        if (!is_array($formats) || !array_is_list($formats) || !$formats || count(array_filter($formats, 'is_string')) !== count($formats) || array_diff($formats, ['popup', 'sticky', 'card', 'inline'])) {
            throw new \InvalidArgumentException('Select at least one valid format');
        }
        $locales = $data['locales'] ?? [];
        if (!is_array($locales) || !$locales || count($locales) > 512) throw new \InvalidArgumentException('Provide 1–512 translations');
        if (!isset($locales['en'])) throw new \InvalidArgumentException('English (en) is required as the fallback language');
        $clean = [];
        foreach ($locales as $lang => $copy) {
            if (!is_string($lang) || !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D', $lang) || !is_array($copy)) {
                throw new \InvalidArgumentException('Use lowercase language tags, for example fi or pt-br');
            }
            $entry = [];
            foreach (['title', 'cta', 'dismiss', 'close', 'details'] as $key) {
                $text = $copy[$key] ?? '';
                if (!is_string($text) || trim($text) === '' || strlen($text) > 400) throw new \InvalidArgumentException("{$lang}: missing or invalid {$key}");
                if (str_contains($text, '{amount}')) throw new \InvalidArgumentException('{amount} is supported only in offer value');
                $entry[$key] = trim($text);
            }
            $offers = $copy['offers'] ?? [];
            if (!is_array($offers) || !array_is_list($offers) || count($offers) < 1 || count($offers) > 6) throw new \InvalidArgumentException("{$lang}: provide 1–6 offers");
            $entry['offers'] = [];
            foreach ($offers as $offer) {
                if (!is_array($offer)) throw new \InvalidArgumentException('Invalid offer');
                $url = $offer['url'] ?? '';
                if (!is_string($url) || strlen($url) > 2000 || !filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['https', 'http'], true)) {
                    throw new \InvalidArgumentException("{$lang}: offer URL must be absolute HTTP(S)");
                }
                $item = ['url' => $url];
                foreach (['label', 'value'] as $key) {
                    if (!is_string($offer[$key] ?? null) || trim($offer[$key]) === '' || strlen($offer[$key]) > 250) throw new \InvalidArgumentException("{$lang}: offer {$key} is required (max 250 bytes)");
                    if ($key === 'label' && str_contains($offer[$key], '{amount}')) throw new \InvalidArgumentException('{amount} is supported only in offer value');
                    $item[$key] = trim($offer[$key]);
                }
                if (isset($offer['amounts'])) {
                    if (!is_array($offer['amounts']) || !$offer['amounts'] || count($offer['amounts']) > 200) throw new \InvalidArgumentException("{$lang}: amounts must map currency codes to numbers");
                    $item['amounts'] = [];
                    foreach ($offer['amounts'] as $currency => $amount) {
                        if (!is_string($currency) || !preg_match('/^[A-Z]{3}$/D', $currency) || (!is_int($amount) && !is_float($amount)) || !is_finite((float)$amount) || $amount < 0 || $amount > 1000000000000) {
                            throw new \InvalidArgumentException("{$lang}: invalid currency amount");
                        }
                        $item['amounts'][$currency] = $amount;
                    }
                }
                if (str_contains($item['value'], '{amount}') && !isset($item['amounts']['USD'])) {
                    throw new \InvalidArgumentException("{$lang}: {amount} requires a USD fallback amount");
                }
                $entry['offers'][] = $item;
            }
            $clean[$lang] = $entry;
        }
        return ['backdrop' => $backdrop, 'delay' => $delay, 'inlineCount' => $count, 'formats' => array_values(array_unique($formats)), 'locales' => $clean];
    }
}
