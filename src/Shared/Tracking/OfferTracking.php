<?php

declare(strict_types=1);

namespace App\Shared\Tracking;

/** Offer integration metadata shared by the editor and routing pipeline. */
final class OfferTracking
{
    public const SOURCES = ['click_id', 'lander_host', 'lander_domain', 'lander_button', 'campaign_slug', 'utm_source', 'utm_campaign', 'utm_medium', 'utm_content', 'utm_term', 'country', 'device', 'browser', 'os', 'visitor_uuid'];

    /** @return array<string,array<string,string>> */
    public static function defaults(): array
    {
        return [
            'manual' => [],
            'affilka' => ['click_id' => 'click_id', 'web_id' => 'lander_domain', 'button' => 'lander_button', 'campaign' => 'campaign_slug', 'utm_source' => 'utm_source', 'utm_campaign' => 'utm_campaign'],
            'affiliate_control' => ['extid' => 'click_id', 's1' => 'lander_domain', 's2' => 'lander_button', 's3' => 'campaign_slug', 's4' => 'utm_source', 's5' => 'utm_campaign'],
            'keitaro' => ['external_id' => 'click_id', 'sub_id_1' => 'lander_domain', 'sub_id_2' => 'lander_button', 'sub_id_3' => 'campaign_slug', 'sub_id_4' => 'utm_source', 'sub_id_5' => 'utm_campaign'],
            'custom' => ['subid' => 'click_id', 'sub1' => 'lander_domain', 'sub2' => 'lander_button', 'sub3' => 'campaign_slug', 'sub4' => 'utm_source', 'sub5' => 'utm_campaign'],
        ];
    }

    /**
     * @param array<string,mixed> $config
     * @return array<string,string>
     */
    public static function parameters(array $config): array
    {
        if (($config['profile'] ?? 'manual') === 'manual') return [];
        $params = $config['params'] ?? [];
        if (!is_array($params)) return [];
        $out = [];
        foreach ($params as $name => $source) {
            if (is_string($name) && preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,39}$/', $name)
                && is_string($source) && in_array($source, self::SOURCES, true)) $out[$name] = $source;
        }
        uasort($out, static fn (string $a, string $b): int => ($a === 'click_id' ? 0 : 1) <=> ($b === 'click_id' ? 0 : 1));
        return $out;
    }

    /** Append only absent keys, preserving signed URLs, repeated values and fragments.
     * @param array<string,string> $params Resolved and URL-encoded values or raw macro tokens.
     */
    public static function append(string $url, array $params): string
    {
        if ($params === []) return $url;
        [$base, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $query = explode('?', $base, 2)[1] ?? '';
        $keys = [];
        foreach (explode('&', $query) as $part) $keys[urldecode(explode('=', $part, 2)[0])] = true;
        $added = [];
        foreach ($params as $key => $value) {
            if (!isset($keys[$key])) $added[] = rawurlencode($key) . '=' . $value;
        }
        if ($added !== []) {
            $separator = !str_contains($base, '?') ? '?' : (str_ends_with($base, '?') || str_ends_with($base, '&') ? '' : '&');
            $base .= $separator . implode('&', $added);
        }
        return $base . ($fragment !== null ? '#' . $fragment : '');
    }
}
