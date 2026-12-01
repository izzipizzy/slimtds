<?php

declare(strict_types=1);

namespace App\Plugin;

use App\Admin\Repository\SettingsRepository;

/** Decides what the PopUp plugin shows: Offer Studio's saved selection when enabled, else the built-in popups. */
final class PopupRotation
{
    /**
     * A broken or missing studio selection never removes the popup: it falls back to the built-in set.
     * @return array<string, mixed>
     */
    public static function current(SettingsRepository $settings): array
    {
        $delay = $settings->getInt('plugin_conversion_delay', 8);
        $behaviorRequired = $settings->getBool('plugin_conversion_behavior_required', true);
        if ($settings->getBool('plugin_offer_studio_enabled', false)) {
            try {
                $saved = json_decode($settings->get('plugin_offer_studio_set', ''), true, 32, JSON_THROW_ON_ERROR);
                if (is_array($saved)) return StudioSet::rotation(StudioSet::validate($saved), $delay, $behaviorRequired);
            } catch (\InvalidArgumentException | \JsonException $e) {
                error_log('[plugins] offer-studio: ' . $e->getMessage());
            }
        }
        return FixedPopups::rotation($delay, $behaviorRequired);
    }

    /**
     * Sets whose events are accepted: the built-in set and the saved studio selection whether or not
     * the studio is currently enabled, so pages opened before a switch keep reporting until they reload.
     * @return list<array<string, mixed>>
     */
    public static function acceptedSets(SettingsRepository $settings): array
    {
        $delay = $settings->getInt('plugin_conversion_delay', 8);
        $sets = FixedPopups::rotation($delay)['sets'];
        try {
            $saved = json_decode($settings->get('plugin_offer_studio_set', ''), true, 32, JSON_THROW_ON_ERROR);
            if (is_array($saved)) $sets = array_merge(StudioSet::rotation(StudioSet::validate($saved), $delay)['sets'], $sets);
        } catch (\InvalidArgumentException | \JsonException) {
            // No valid saved selection: only built-in popup events can exist.
        }
        return $sets;
    }
}
