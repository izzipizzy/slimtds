<?php

declare(strict_types=1);

namespace App\Admin\Form;

final class OfferForm
{
    /**
     * @param array<string,mixed> $data
     * @return array<string,string>
     */
    public function validate(array $data): array
    {
        $errors = [];

        if (isset($data['tracking_profile'])) {
            $profile = $data['tracking_profile'];
            $names = $data['tracking_names'] ?? [];
            $sources = $data['tracking_sources'] ?? [];
            if (!is_string($profile) || !array_key_exists($profile, \App\Shared\Tracking\OfferTracking::defaults())
                || !is_array($names) || !is_array($sources) || count($names) > 30 || count($names) !== count($sources)) {
                $errors['tracking'] = 'validation.pattern';
            } elseif ($profile !== 'manual') {
                $seen = [];
                $hasClick = false;
                foreach ($names as $i => $name) {
                    $source = $sources[$i] ?? '';
                    if ($source === '') continue;
                    if (!is_string($name) || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,39}$/', $name)
                        || isset($seen[$name]) || !in_array($source, \App\Shared\Tracking\OfferTracking::SOURCES, true)) {
                        $errors['tracking'] = 'validation.pattern';
                        continue;
                    }
                    if ($profile === 'affiliate_control' && !in_array($name, ['extid', 's1', 's2', 's3', 's4', 's5'], true)) $errors['tracking'] = 'validation.pattern';
                    $seen[$name] = true;
                    if ($source === 'click_id') {
                        $hasClick = true;
                        if (($profile === 'affiliate_control' && $name !== 'extid') || ($profile === 'keitaro' && $name !== 'external_id')) $errors['tracking'] = 'validation.pattern';
                        $query = explode('#', explode('?', (string)($data['url'] ?? ''), 2)[1] ?? '', 2)[0];
                        foreach (explode('&', $query) as $part) {
                            [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
                            if (urldecode($key) === $name && urldecode($value) !== '{click_id}') $errors['tracking'] = 'offers.integration.click_conflict';
                        }
                    }
                }
                if (!$hasClick) $errors['tracking'] = 'offers.integration.click_required';
            }
        }

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'validation.required';
        } elseif (mb_strlen($name) > 120) {
            $errors['name'] = 'validation.max_length';
        }

        $url = trim((string)($data['url'] ?? ''));
        if ($url === '') {
            $errors['url'] = 'validation.required';
        } elseif (!filter_var(UrlMacroSampler::sample($url), FILTER_VALIDATE_URL)) {
            $errors['url'] = 'validation.pattern';
        }

        $payout = (string)($data['payout_default'] ?? '');
        if ($payout !== '' && !is_numeric($payout)) {
            $errors['payout_default'] = 'validation.pattern';
        }

        $currency = (string)($data['currency'] ?? 'USD');
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            $errors['currency'] = 'validation.pattern';
        }

        // Validate postback_urls_raw — one URL per line, macros allowed
        $raw = trim((string)($data['postback_urls_raw'] ?? ''));
        if ($raw !== '') {
            $lines = array_filter(
                array_map('trim', explode("\n", str_replace("\r", '', $raw))),
                static fn (string $l) => $l !== '',
            );
            $parsed = [];
            foreach ($lines as $line) {
                // Reduce macros to a concrete sample, then validate (same as offer URL)
                if (!filter_var(UrlMacroSampler::sample($line), FILTER_VALIDATE_URL)) {
                    $errors['postback_urls'] = 'validation.pattern';
                    break;
                }
                $parsed[] = $line;
            }
            if (!isset($errors['postback_urls'])) {
                $data['postback_urls'] = $parsed;
            }
        } else {
            $data['postback_urls'] = [];
        }

        return $errors;
    }

    /**
     * Extract the validated postback_urls array from submitted form data.
     * Must be called after validate() succeeds.
     *
     * @param  array<string,mixed> $data
     * @return list<string>
     */
    public function extractPostbackUrls(array $data): array
    {
        $raw = trim((string)($data['postback_urls_raw'] ?? ''));
        if ($raw === '') {
            return [];
        }
        $lines = array_filter(
            array_map('trim', explode("\n", str_replace("\r", '', $raw))),
            static fn (string $l) => $l !== '',
        );
        return array_values($lines);
    }

    /**
     * @param array<string,mixed> $data
     * @return array{profile:string,params:array<string,string>}
     */
    public function extractTracking(array $data): array
    {
        $profile = (string)($data['tracking_profile'] ?? 'manual');
        $params = [];
        if ($profile !== 'manual') {
            foreach ($data['tracking_names'] ?? [] as $i => $name) {
                $source = $data['tracking_sources'][$i] ?? '';
                if ($source !== '') $params[(string)$name] = (string)$source;
            }
        }
        return ['profile' => $profile, 'params' => $params];
    }
}
