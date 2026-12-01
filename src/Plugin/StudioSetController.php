<?php

declare(strict_types=1);

namespace App\Plugin;

use App\Admin\Repository\SettingsRepository;
use App\Shared\Db\Connection;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Admin API for the Offer Studio editor: read and save what the PopUp plugin rotates. */
final class StudioSetController
{
    public function __construct(private readonly SettingsRepository $settings, private readonly Connection $db) {}

    public function __invoke(Request $request, Response $response): Response
    {
        if ($request->getMethod() === 'POST') {
            $body = $request->getParsedBody();
            try {
                if (!is_array($body) || !is_bool($body['enabled'] ?? null) || !is_array($body['set'] ?? null)) throw new \InvalidArgumentException('Invalid request');
                $set = StudioSet::validate($body['set']);
            } catch (\InvalidArgumentException $e) {
                return $this->json($response->withStatus(422), ['error' => $e->getMessage()]);
            }
            $this->settings->set('plugin_offer_studio_set', json_encode($set, JSON_THROW_ON_ERROR));
            $this->settings->set('plugin_offer_studio_enabled', $body['enabled'] ? '1' : '0');
        }
        return $this->json($response, $this->state($request));
    }

    /** @return array<string, mixed> */
    private function state(Request $request): array
    {
        $saved = null;
        try {
            $decoded = json_decode($this->settings->get('plugin_offer_studio_set', ''), true, 32, JSON_THROW_ON_ERROR);
            if (is_array($decoded)) $saved = StudioSet::validate($decoded);
        } catch (\InvalidArgumentException | \JsonException) {
            // Unsaved or no longer valid (library changed): the editor starts from the defaults.
        }
        $catalog = StudioSet::catalog();
        $usable = StudioSet::usableOffers();
        $root = dirname(__DIR__, 2) . '/resources/offer-studio/';
        $offers = [];
        foreach ($catalog['offers'] as $offer) {
            if (($offer['category'] ?? '') !== 'casino') continue;
            $offers[] = $offer + ['usable' => isset($usable[$offer['id']])];
        }
        $languages = array_keys(json_decode((string)file_get_contents($root . 'locales.json'), true, 32, JSON_THROW_ON_ERROR));
        return [
            'enabled' => $this->settings->getBool('plugin_offer_studio_enabled', false),
            'popupEnabled' => $this->settings->getBool('plugin_conversion_enabled', false),
            'delay' => $this->settings->getInt('plugin_conversion_delay', 8),
            'saved' => $saved !== null,
            'set' => $saved ?? StudioSet::defaults(),
            'csrf' => $request->getAttribute('csrf_token'),
            'catalog' => ['templates' => array_map(fn($t) => ['id' => $t['id'], 'name' => $t['name'], 'format' => Rotation::format($t['format'])], $catalog['templates']),
                'offers' => $offers, 'art' => $catalog['art'], 'countryCurrencies' => $catalog['countryCurrencies'], 'languages' => $languages],
            'stats' => $this->stats(),
        ];
    }

    /** @return list<array<string, mixed>>|null Impressions and clicks per design, offer and image over 30 days; null when unavailable. */
    private function stats(): ?array
    {
        try {
            return $this->db->fetchAll("SELECT layout_id, offer_id, art_id, count(*) FILTER (WHERE event='impression') AS impressions, count(*) FILTER (WHERE event='click') AS clicks
                FROM core.plugin_conversion_events WHERE set_id = :set AND created_at >= now() - interval '30 days'
                GROUP BY GROUPING SETS ((layout_id), (offer_id), (art_id)) ORDER BY clicks DESC, impressions DESC", ['set' => StudioSet::SET_ID]);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @param array<string, mixed> $data */
    private function json(Response $response, array $data): Response
    {
        $response->getBody()->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withHeader('Cache-Control', 'no-store');
    }
}
