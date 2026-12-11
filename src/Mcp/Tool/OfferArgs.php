<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

/** The offer fields create_offer and update_offer share, and their mapping onto the admin offer form. */
final class OfferArgs
{
    /** @return array<string,mixed> */
    public static function properties(bool $creating): array
    {
        $props = [
            'name'          => ['type' => 'string', 'description' => 'Up to 120 characters.'],
            'url'           => ['type' => 'string', 'description' => 'Absolute URL the visitor is sent to; macros such as {click_id}, {country}, {payout} are expanded per click.'],
            'payout'        => ['type' => ['number', 'null'], 'description' => 'Default payout per conversion' . ($creating ? '.' : '; null clears it.')],
            'currency'      => ['type' => 'string', 'pattern' => '^[A-Z]{3}$', 'description' => $creating ? 'Default USD.' : 'Three-letter code.'],
            'is_active'     => ['type' => 'boolean', 'description' => $creating ? 'Default true. Inactive offers are skipped by rotation.' : 'Inactive offers are skipped by rotation.'],
            'postback_urls' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Outgoing S2S postback URL templates fired on conversions' . ($creating ? '.' : '; replaces the whole list, [] removes all.')],
        ];
        if ($creating) {
            return Schema::object($props, ['name', 'url']);
        }
        return Schema::object(['offer' => ['type' => 'string', 'description' => 'Offer id, or its exact name when that is unique.']] + $props, ['offer']);
    }

    /**
     * Arguments laid over the current values, in the shape OfferForm::validate() reads.
     * @param array<string,mixed> $args
     * @param array{name:string, url:string, payout:?string, currency:string, is_active:bool, postback_urls:list<string>} $current
     * @return array<string,mixed>
     */
    public static function formData(array $args, array $current): array
    {
        $payout = $current['payout'];
        if (array_key_exists('payout', $args)) {
            $p = $args['payout'];
            if ($p !== null && !is_int($p) && !is_float($p)) {
                throw new ToolError('"payout" must be a number or null.');
            }
            $payout = $p === null ? null : (string)$p;
        }
        $urls = WriteSupport::postbackUrls($args) ?? $current['postback_urls'];
        return [
            'name'              => WriteSupport::optionalString($args, 'name') ?? $current['name'],
            'url'               => WriteSupport::optionalString($args, 'url') ?? $current['url'],
            'payout_default'    => $payout ?? '',
            'currency'          => WriteSupport::optionalString($args, 'currency') ?? $current['currency'],
            'is_active'         => WriteSupport::optionalBool($args, 'is_active') ?? $current['is_active'],
            'postback_urls_raw' => implode("\n", $urls),
        ];
        // tracking_* keys, when present, are only for validation; the
        // repository ignores them and keeps the stored tracking.
    }
}
