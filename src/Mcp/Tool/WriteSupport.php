<?php

declare(strict_types=1);

namespace App\Mcp\Tool;

use App\Admin\Repository\Offer;
use App\Admin\Repository\OfferRepository;

/**
 * What the write tools share: finding an offer by id or exact name without
 * guessing, describing one the same way everywhere, and turning the admin
 * forms' error codes into sentences a model can act on.
 */
final class WriteSupport
{
    public const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public const TRASH_MODES = [
        0 => 'blank page (200)',
        1 => '302 redirect to trash_url',
        2 => '403',
        3 => '404',
        4 => '301 redirect to trash_url',
        5 => '307 redirect to trash_url',
        6 => 'meta refresh to trash_url',
        7 => 'js redirect to trash_url',
    ];

    public const SLUG_RULE = 'Omit slug for a random 6-character Base58 one, or give 3-16 ASCII letters and digits '
        . '(regex ^[a-zA-Z0-9]{3,16}$): no hyphens, underscores or dots; "mcp", "admin" and "postback" are reserved.';

    private const FIELD_MESSAGES = [
        'slug'           => ['campaigns.slug_invalid' => 'Invalid slug. ' . self::SLUG_RULE, 'campaigns.slug_taken' => 'This slug is already used by another campaign.'],
        'trash_mode'     => ['validation.pattern' => 'trash_mode must be an integer 0-7.'],
        'trash_url'      => ['validation.pattern' => 'This trash_mode needs trash_url: an absolute http(s) URL (macros allowed) or {offer:<name|id>}.'],
        'url'            => ['validation.required' => 'url is required.', 'validation.pattern' => 'url must be an absolute http(s) URL; macros such as {click_id} are allowed.'],
        'payout_default' => ['validation.pattern' => 'payout must be a number.'],
        'currency'       => ['validation.pattern' => 'currency must be a three-letter upper-case code such as USD.'],
        'postback_urls'  => ['validation.pattern' => 'Every postback URL must be an absolute http(s) URL; macros such as {click_id} are allowed.'],
        'name'           => ['validation.required' => 'name is required.', 'validation.max_length' => 'name is at most 120 characters.'],
        'tracking'       => [
            'offers.integration.click_conflict' => 'The offer\'s tracking setup passes the click id in a URL parameter, and the new url sets that parameter to something else. Leave it out of the url (or set it to {click_id}).',
            'offers.integration.click_required' => 'The offer\'s tracking setup has no click id parameter; fix it in the admin.',
            'validation.pattern'                => 'The offer\'s stored tracking setup is invalid; fix it in the admin.',
        ],
    ];

    public function __construct(private readonly OfferRepository $offers) {}

    public function offer(string $ref): Offer
    {
        if (preg_match(self::UUID, $ref) === 1) {
            $offer = $this->offers->findById($ref);
        } else {
            $n = $this->offers->countByName($ref);
            if ($n > 1) {
                throw new ToolError("{$n} offers are named \"{$ref}\". Pass the offer id instead (list_offers shows it).");
            }
            $offer = $n === 1 ? $this->offers->findByName($ref) : null;
        }
        if ($offer === null) {
            throw new ToolError("No offer \"{$ref}\". Call list_offers for ids and names.");
        }
        return $offer;
    }

    /** @return array<string,mixed> */
    public static function describeOffer(Offer $o, ?int $flowRefs = null): array
    {
        $out = [
            'id'            => $o->id,
            'name'          => $o->name,
            'url'           => $o->url,
            'payout'        => $o->payoutDefault === null ? null : (float)$o->payoutDefault,
            'currency'      => $o->currency,
            'is_active'     => $o->isActive,
            'postback_urls' => $o->postbackUrls,
        ];
        if ($flowRefs !== null) {
            $out['used_in_flows'] = $flowRefs;
        }
        return $out;
    }

    /**
     * @param array<string,string> $errors field => translation key, as the admin forms return them
     * @return never
     */
    public static function reject(array $errors): never
    {
        $lines = [];
        foreach ($errors as $field => $code) {
            $lines[] = self::FIELD_MESSAGES[$field][$code] ?? "{$field}: invalid ({$code}).";
        }
        throw new ToolError(implode(' ', $lines));
    }

    /** @param array<string,mixed> $args */
    public static function optionalString(array $args, string $key): ?string
    {
        if (!array_key_exists($key, $args) || $args[$key] === null) {
            return null;
        }
        if (!is_string($args[$key])) {
            throw new ToolError("\"{$key}\" must be a string.");
        }
        return trim($args[$key]);
    }

    /** @param array<string,mixed> $args */
    public static function optionalBool(array $args, string $key): ?bool
    {
        if (!array_key_exists($key, $args) || $args[$key] === null) {
            return null;
        }
        if (!is_bool($args[$key])) {
            throw new ToolError("\"{$key}\" must be true or false.");
        }
        return $args[$key];
    }

    /**
     * Postback URL templates, one per entry. The admin form takes them one
     * per line, so a line break inside an entry would split it in two.
     * @param array<string,mixed> $args
     * @return list<string>|null
     */
    public static function postbackUrls(array $args): ?array
    {
        if (!array_key_exists('postback_urls', $args) || $args['postback_urls'] === null) {
            return null;
        }
        $urls = $args['postback_urls'];
        if (!is_array($urls) || !array_is_list($urls)) {
            throw new ToolError('"postback_urls" must be an array of URL strings ([] removes them all).');
        }
        $out = [];
        foreach ($urls as $u) {
            if (!is_string($u) || trim($u) === '' || preg_match('/[\r\n]/', $u) === 1) {
                throw new ToolError('Every entry of "postback_urls" must be a non-empty single-line URL string.');
            }
            $out[] = trim($u);
        }
        return $out;
    }

    /**
     * The admin form accepts anything FILTER_VALIDATE_URL does, file:// and
     * gopher:// included. A delegated key gets less: only http(s), because
     * these URLs end up fetched or followed on someone's behalf.
     */
    public static function requireHttp(string $url, string $field): void
    {
        if (preg_match('#^https?://#i', trim($url)) !== 1) {
            throw new ToolError("\"{$field}\" must start with http:// or https://.");
        }
    }

    /** The public link of a campaign. */
    public static function campaignUrl(string $slug): string
    {
        return rtrim((string)($_ENV['APP_URL'] ?? 'https://slimtds.local'), '/') . '/' . $slug;
    }
}
