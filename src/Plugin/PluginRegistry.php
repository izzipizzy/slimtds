<?php

declare(strict_types=1);

namespace App\Plugin;

use App\Admin\Repository\SettingsRepository;

/** Explicit allowlist: adding a plugin never executes uploaded PHP or arbitrary JS. */
final class PluginRegistry
{
    /** @return list<Plugin> */
    public static function definitions(): array { return [new ConversionPlugin()]; }

    /** @return array<string,array<string,mixed>> */
    public static function enabled(SettingsRepository $settings): array
    {
        $result = [];
        foreach (self::definitions() as $plugin) {
            $prefix = 'plugin_' . $plugin->id();
            if (!$settings->getBool($prefix . '_enabled', false)) continue;
            try {
                $result[$plugin->id()] = $plugin->id()==='conversion' ? [] : $plugin->configuration($settings->get($prefix . '_config', '{}'));
            } catch (\InvalidArgumentException | \JsonException $e) {
                // Invalid configuration fails closed; tracking continues normally.
                error_log('[plugins] ' . $plugin->id() . ': ' . $e->getMessage());
            }
        }
        return $result;
    }
}
