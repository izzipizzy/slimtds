<?php

declare(strict_types=1);

use App\Admin\Repository\CampaignRepository;
use App\Admin\Repository\SettingsRepository;
use App\Engine\GeoLookup;
use App\Plugin\ConfigController;
use App\Plugin\PopupRotation;
use App\Plugin\RotationEventController;
use App\Plugin\StudioSet;
use App\Plugin\StudioSetController;
use App\Shared\CampaignIdGenerator;
use App\Shared\Db\Connection;
use App\Shared\RateLimit\RateLimiter;
use Ramsey\Uuid\Uuid;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

beforeEach(function (): void {
    $this->db = new Connection(pdo());
    $this->settings = new SettingsRepository($this->db);
    $this->campaigns = new CampaignRepository($this->db, new CampaignIdGenerator());
    $this->previous = [];
    foreach (['plugin_conversion_enabled', 'plugin_offer_studio_enabled', 'plugin_offer_studio_set'] as $key) $this->previous[$key] = $this->settings->get($key, '');
    $this->settings->set('plugin_conversion_enabled', '1');
    $this->campaign = $this->campaigns->create(['name' => 'Offer Studio test', 'slug' => 'studio' . bin2hex(random_bytes(5)), 'is_active' => true, 'conversion_popups' => true]);
    $this->rotation = function (): array {
        $request = (new ServerRequestFactory())->createServerRequest('GET', 'https://tds.test/plugins/config')->withQueryParams(['c' => $this->campaign->slug]);
        $response = (new ConfigController($this->settings, new GeoLookup('/nonexistent-geoip'), $this->campaigns))($request, new Response());
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR)['plugins']['conversion']['rotation'];
    };
    $this->api = function (?array $body = null): Response {
        $request = (new ServerRequestFactory())->createServerRequest($body === null ? 'GET' : 'POST', 'https://tds.test/admin/plugins/studio')->withAttribute('csrf_token', 'test-token');
        if ($body !== null) $request = $request->withParsedBody($body);
        $response = (new StudioSetController($this->settings, $this->db))($request, new Response());
        assert($response instanceof Response);
        return $response;
    };
    $this->studioSet = ['layouts' => ['split', 'sticky'], 'offers' => ['offer-11', 'offer-19', 'offer-24'], 'art' => ['source-1', 'source-4'], 'count' => 2, 'backdrop' => ['opacity' => 70, 'blur' => 10]];
});

afterEach(function (): void {
    $this->campaigns->delete($this->campaign->id);
    foreach ($this->previous as $key => $value) $this->settings->set($key, $value);
});

test('popup shows built-in designs until Offer Studio is enabled with a saved selection', function (): void {
    $this->settings->set('plugin_offer_studio_enabled', '0');
    $this->settings->set('plugin_offer_studio_set', '');
    expect(($this->rotation)()['sets'][0]['id'])->toBe('casino-fixed');

    $response = ($this->api)(['enabled' => true, 'set' => $this->studioSet]);
    expect($response->getStatusCode())->toBe(200);
    $set = ($this->rotation)()['sets'][0];
    expect($set['id'])->toBe(StudioSet::SET_ID)
        ->and($set['layouts'])->toBe(['split', 'sticky'])
        ->and($set['count'])->toBe(2)
        ->and($set['destinationPolicy'])->toBe('site')
        ->and($set['delay'])->toBe($this->settings->getInt('plugin_conversion_delay', 8));

    ($this->api)(['enabled' => false, 'set' => $this->studioSet]);
    expect(($this->rotation)()['sets'][0]['id'])->toBe('casino-fixed');
});

test('a broken stored selection silently falls back to the built-in popups', function (string $stored): void {
    $this->settings->set('plugin_offer_studio_enabled', '1');
    $this->settings->set('plugin_offer_studio_set', $stored);
    expect(($this->rotation)()['sets'][0]['id'])->toBe('casino-fixed');
})->with(['{broken', '"text"', '{"layouts":["nope"],"offers":[],"art":[]}', '']);

test('studio campaign opt-in and global switch still belong to PopUp', function (): void {
    ($this->api)(['enabled' => true, 'set' => $this->studioSet]);
    $this->settings->set('plugin_conversion_enabled', '0');
    $request = (new ServerRequestFactory())->createServerRequest('GET', 'https://tds.test/plugins/config')->withQueryParams(['c' => $this->campaign->slug]);
    $response = (new ConfigController($this->settings, new GeoLookup('/nonexistent-geoip'), $this->campaigns))($request, new Response());
    expect(json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR)['plugins'])->toBe([]);
});

test('invalid saves are rejected and leave the stored selection untouched', function (array $body): void {
    ($this->api)(['enabled' => true, 'set' => $this->studioSet]);
    $before = $this->settings->get('plugin_offer_studio_set');
    $response = ($this->api)($body);
    expect($response->getStatusCode())->toBe(422)
        ->and(json_decode((string)$response->getBody(), true)['error'])->toBeString()
        ->and($this->settings->get('plugin_offer_studio_set'))->toBe($before);
})->with([
    'enabled not boolean' => [['enabled' => '1', 'set' => ['layouts' => ['split'], 'offers' => ['offer-11', 'offer-19'], 'art' => ['source-1']]]],
    'no set' => [['enabled' => true]],
    'unverified money offer' => [['enabled' => true, 'set' => ['layouts' => ['split'], 'offers' => ['offer-0', 'offer-19'], 'art' => ['source-1']]]],
]);

test('editor state exposes the catalog, defaults and csrf token but no source data', function (): void {
    $this->settings->set('plugin_offer_studio_set', '');
    $state = json_decode((string)($this->api)()->getBody(), true, 512, JSON_THROW_ON_ERROR);
    expect($state['saved'])->toBeFalse()
        ->and($state['set'])->toBe(StudioSet::defaults())
        ->and($state['csrf'])->toBe('test-token')
        ->and($state['catalog']['templates'])->toHaveCount(24)
        ->and(array_sum(array_column($state['catalog']['offers'], 'usable')))->toBe(count(StudioSet::usableOffers()));
    foreach ($state['catalog']['offers'] as $offer) expect($offer)->not->toHaveKeys(['url', 'host', 'source', 'screenshot']);
});

test('studio events are recorded while enabled and after switching the studio off', function (): void {
    $events = new RotationEventController($this->settings, $this->db, new RateLimiter($this->db));
    $ids = [];
    $send = function (array $patch = []) use ($events, &$ids): int {
        $event = $patch + ['token' => RotationEventController::token(), 'event' => 'impression', 'setId' => StudioSet::SET_ID,
            'eventId' => $ids[] = Uuid::uuid4()->toString(), 'visit' => Uuid::uuid4()->toString(), 'showId' => Uuid::uuid4()->toString(),
            'compositionId' => 'split:offer-11:offer-19:source-1:source-4', 'layoutId' => 'split',
            'offerId' => 'offer-11', 'artId' => 'source-1', 'position' => 1, 'language' => 'en', 'country' => 'ES', 'currency' => 'EUR'];
        $request = (new ServerRequestFactory())->createServerRequest('POST', 'https://tds.test/plugins/event', ['REMOTE_ADDR' => '198.51.100.' . random_int(1, 254)]);
        $request->getBody()->write(json_encode($event, JSON_THROW_ON_ERROR));
        return $events->event($request, new Response())->getStatusCode();
    };

    ($this->api)(['enabled' => true, 'set' => $this->studioSet]);
    expect($send())->toBe(204);
    // A page that loaded the studio set before the switch keeps reporting until it reloads.
    ($this->api)(['enabled' => false, 'set' => $this->studioSet]);
    expect($send())->toBe(204);
    expect(array_column(PopupRotation::acceptedSets($this->settings), 'id'))->toBe([StudioSet::SET_ID, 'casino-fixed']);
    // Items outside the saved selection and unknown sets are still rejected.
    expect($send(['layoutId' => 'chest']))->toBe(422)
        ->and($send(['setId' => 'other']))->toBe(422);

    $this->db->execute('DELETE FROM core.plugin_conversion_events WHERE event_id = ANY(CAST(:ids AS uuid[]))', ['ids' => '{' . implode(',', $ids) . '}']);
});
