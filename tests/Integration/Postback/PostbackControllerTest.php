<?php

declare(strict_types=1);

use App\Admin\Repository\CampaignRepository;
use App\Admin\Repository\OfferRepository;
use App\Engine\MacroExpander;
use App\Postback\PostbackController;
use App\Postback\PostbackOutbox;
use App\Shared\CampaignIdGenerator;
use App\Shared\Db\Connection;
use App\Shared\Telegram\TelegramNotifier;
use App\Admin\Repository\SettingsRepository;
use App\Shared\Notification\NotificationRegistry;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

beforeEach(function (): void {
    $pdo = pdo();
    $pdo->exec('DELETE FROM core.conversions');
    $pdo->exec('DELETE FROM stats.clicks');
    $pdo->exec('DELETE FROM core.offers');
    $pdo->exec('DELETE FROM core.campaigns');

    $this->db   = new Connection($pdo);
    $cRepo      = new CampaignRepository($this->db, new CampaignIdGenerator());
    $this->oRepo = new OfferRepository($this->db);

    $outbox     = new PostbackOutbox($this->db, $this->oRepo, new MacroExpander());
    $this->ctrl = new PostbackController(
        $this->oRepo,
        $cRepo,
        $this->db,
        new TelegramNotifier(null, null),
        $outbox,
        new SettingsRepository($this->db),
        new NotificationRegistry(),
    );

    $this->camp  = $cRepo->create(['name' => 'PB Campaign', 'slug' => 'pb01', 'is_active' => '1']);
    $this->offer = $this->oRepo->create([
        'name'      => 'PB Offer',
        'url'       => 'https://example.com/',
        'is_active' => '1',
    ]);

    // Insert a click row directly for the current month partition.
    // visitor_uuid and ip are NOT NULL. offer_id is set to the click's served
    // offer (as the engine does on the redirect path) so offer-token postbacks
    // are validated against the offer the click was actually routed to.
    $pdo->exec(
        "INSERT INTO stats.clicks (id, campaign_id, offer_id, visitor_uuid, ip)
         VALUES (uuidv7(), '{$this->camp->id}', '{$this->offer->id}', gen_random_uuid()::uuid, '1.1.1.1')",
    );
});

function pbRequest(array $params): \Psr\Http\Message\ServerRequestInterface
{
    $uri = '/postback?' . http_build_query($params);
    return (new ServerRequestFactory())->createServerRequest('GET', $uri);
}

// Helper to get (and cache per test) a stable click id inserted in beforeEach
function clickId(object $test): string
{
    /** @var object{db: Connection} $test */
    return (string)$test->db->fetchScalar(
        "SELECT id FROM stats.clicks ORDER BY created_at DESC LIMIT 1",
    );
}

test('happy path: postback creates conversion and returns ok+updated=false', function (): void {
    $cid   = clickId($this);
    $token = $this->offer->postbackToken;

    $req  = pbRequest(['subid' => $cid, 'token' => $token, 'payout' => '5.50', 'status' => 'approved']);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(200);

    $body = json_decode((string)$resp->getBody(), true);
    expect($body['ok'])->toBeTrue();
    expect($body['updated'])->toBeFalse();

    $row = $this->db->fetchOne(
        'SELECT payout, status FROM core.conversions WHERE click_id = :cid',
        ['cid' => $cid],
    );
    expect($row)->not->toBeNull();
    expect((float)$row['payout'])->toBe(5.5);
    expect($row['status'])->toBe('approved');
});

test('second postback updates existing row, updated=true, count stays 1', function (): void {
    $cid   = clickId($this);
    $token = $this->offer->postbackToken;

    // First call
    ($this->ctrl)(pbRequest(['subid' => $cid, 'token' => $token, 'payout' => '5.50', 'status' => 'approved']), new Response());

    // Second call
    $resp = ($this->ctrl)(pbRequest(['subid' => $cid, 'token' => $token, 'payout' => '7.00', 'status' => 'approved']), new Response());

    expect($resp->getStatusCode())->toBe(200);

    $body = json_decode((string)$resp->getBody(), true);
    expect($body['ok'])->toBeTrue();
    expect($body['updated'])->toBeTrue();

    $count = (int)$this->db->fetchScalar(
        'SELECT count(*) FROM core.conversions WHERE click_id = :cid',
        ['cid' => $cid],
    );
    expect($count)->toBe(1);

    $row = $this->db->fetchOne(
        'SELECT payout FROM core.conversions WHERE click_id = :cid',
        ['cid' => $cid],
    );
    expect((float)$row['payout'])->toBe(7.0);
});

test('unknown token returns 404', function (): void {
    $cid = clickId($this);

    $req  = pbRequest(['subid' => $cid, 'token' => 'totally_invalid_token_xyz']);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(404);
});

test('offer token rejects postback for a click routed to a different offer', function (): void {
    $cid = clickId($this);

    // A second global offer with its own token. The seeded click belongs to
    // $this->offer, so claiming it with a different offer's token must fail.
    $otherOffer = $this->oRepo->create([
        'name'      => 'Other Offer',
        'url'       => 'https://other.example/',
        'is_active' => '1',
    ]);

    $req  = pbRequest(['subid' => $cid, 'token' => $otherOffer->postbackToken, 'payout' => '9.99', 'status' => 'approved']);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(409);

    // The victim click's conversion must not have been created/overwritten.
    $count = (int)$this->db->fetchScalar(
        'SELECT count(*) FROM core.conversions WHERE click_id = :cid',
        ['cid' => $cid],
    );
    expect($count)->toBe(0);
});

test('shared offer accepts postback for click from any campaign', function (): void {
    $cid = clickId($this);

    // Same offer is reused by another campaign's flow; postback for camp1 click + same token works
    $db    = $this->db;
    $cRepo = new CampaignRepository($db, new CampaignIdGenerator());

    $camp2 = $cRepo->create(['name' => 'Other Camp', 'slug' => 'pb02', 'is_active' => '1']);
    // Note: $this->offer is global. We don't need to recreate.

    $req  = pbRequest(['subid' => $cid, 'token' => $this->offer->postbackToken, 'payout' => '4.00']);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(200);
    $row = $this->db->fetchOne('SELECT campaign_id FROM core.conversions WHERE click_id = :cid', ['cid' => $cid]);
    expect($row['campaign_id'])->toBe($this->camp->id); // conversion attributed to click's campaign
});

test('registration, first deposit, repeated deposits and CPA are distinct retry-safe events', function (): void {
    $cid = clickId($this);
    $base = ['subid' => $cid, 'token' => $this->offer->postbackToken, 'status' => 'approved'];
    $events = [
        ['event' => 'registration', 'request_id' => 'r1', 'payout' => '100', 'status' => 'pending'],
        ['event' => 'first_deposit', 'request_id' => 'd1', 'amount' => '25', 'payout' => '25'],
        ['event' => 'deposit', 'request_id' => 'd1', 'amount' => '25'],
        ['event' => 'deposit', 'request_id' => 'd2', 'amount' => '30'],
        ['event' => 'cpa', 'request_id' => 'd1', 'payout' => '40'],
    ];
    foreach ($events as $event) {
        $response = ($this->ctrl)(pbRequest($event + $base), new Response());
        expect($response->getStatusCode())->toBe(200);
    }
    $again = ($this->ctrl)(pbRequest($events[3] + $base), new Response());
    expect($again->getStatusCode())->toBe(200);
    expect((int)$this->db->fetchScalar('SELECT count(*) FROM core.conversions WHERE click_id = :id', ['id' => $cid]))->toBe(5);
    expect((float)$this->db->fetchScalar('SELECT sum(payout) FROM core.conversions WHERE click_id = :id', ['id' => $cid]))->toBe(40.0);
    $deposits = $this->db->fetchAll("SELECT amount FROM core.conversions WHERE click_id = :id AND event_type = 'deposit' ORDER BY amount", ['id' => $cid]);
    expect(array_map(fn ($row) => (float)$row['amount'], $deposits))->toBe([25.0, 30.0]);
    $repo = new \App\Admin\Repository\ClickRepository($this->db);
    expect($repo->summary(['is_trash' => 'all'])['clicks'])->toBe(1);
    expect($repo->breakdown('campaign', ['is_trash' => 'all'])[0]['clicks'])->toBe(1);
    $conversionRepo = new \App\Admin\Repository\ConversionRepository($this->db);
    expect($conversionRepo->count(['event' => 'deposit']))->toBe(2);
});

test('event retries do not enqueue duplicate outgoing postbacks', function (): void {
    $this->oRepo->update($this->offer->id, ['name' => 'PB Offer', 'url' => 'https://example.com/', 'postback_urls' => ['https://source.example/postback?click={click_id}&payout={payout}']]);
    $params = ['subid' => clickId($this), 'token' => $this->offer->postbackToken, 'event' => 'cpa', 'request_id' => 'reward1', 'status' => 'pending', 'payout' => '10'];
    ($this->ctrl)(pbRequest($params), new Response());
    ($this->ctrl)(pbRequest($params), new Response());
    expect((int)$this->db->fetchScalar('SELECT count(*) FROM core.postback_deliveries'))->toBe(1);
    $params['status'] = 'approved';
    ($this->ctrl)(pbRequest($params), new Response());
    expect((int)$this->db->fetchScalar('SELECT count(*) FROM core.postback_deliveries'))->toBe(2);
    expect((int)$this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(1);
});

test('repeated-event postbacks require a resolved request id and valid amount', function (): void {
    $base = ['subid' => clickId($this), 'token' => $this->offer->postbackToken, 'event' => 'deposit', 'status' => 'approved'];
    foreach ([[], ['request_id' => '{requestId}'], ['request_id' => 'a', 'amount' => '-1']] as $extra) {
        expect(($this->ctrl)(pbRequest($extra + $base), new Response())->getStatusCode())->toBe(400);
    }
    expect((int)$this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(0);
});

test('chargebacks preserve CPA history and subtract affiliate earnings once', function (): void {
    $base = ['subid' => clickId($this), 'token' => $this->offer->postbackToken, 'status' => 'approved'];
    ($this->ctrl)(pbRequest(['event' => 'cpa', 'request_id' => 'pay1', 'payout' => '50'] + $base), new Response());
    $reversal = ['event' => 'chargeback', 'request_id' => 'refund1', 'payout' => '50'] + $base;
    ($this->ctrl)(pbRequest($reversal), new Response());
    ($this->ctrl)(pbRequest($reversal), new Response());
    expect((int)$this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(2);
    expect((float)$this->db->fetchScalar("SELECT sum(payout) FROM core.conversions WHERE status = 'approved'"))->toBe(0.0);
});

test('request logs link accepted, duplicate and updated events without adding conversions or outbox retries', function (): void {
    $this->db->execute('DELETE FROM core.postback_requests');
    $app = \Slim\Factory\AppFactory::create();
    $app->get('/postback', $this->ctrl);
    $app->addRoutingMiddleware();
    $app->addErrorMiddleware(false, false, false);
    $app->add(new \App\Postback\RequestLogMiddleware(new \App\Shared\Postback\RequestLog($this->db)));
    $params = ['subid' => clickId($this), 'token' => $this->offer->postbackToken, 'event' => 'cpa', 'request_id' => 'order-1', 'payout' => '5'];
    expect($app->handle(pbRequest($params))->getStatusCode())->toBe(200);
    expect($app->handle(pbRequest($params))->getStatusCode())->toBe(200);
    expect($app->handle(pbRequest(array_replace($params, ['payout' => '7'])))->getStatusCode())->toBe(200);
    $rows = $this->db->fetchAll('SELECT conversion_id, outcome, offer_id, campaign_id FROM core.postback_requests ORDER BY received_at');
    expect(array_column($rows, 'outcome'))->toBe(['accepted', 'duplicate', 'updated']);
    $conversion = (string)$this->db->fetchScalar('SELECT id FROM core.conversions LIMIT 1');
    expect(array_column($rows, 'conversion_id'))->toBe([$conversion, $conversion, $conversion]);
    expect(array_column($rows, 'offer_id'))->toBe(array_fill(0, 3, $this->offer->id));
    expect($this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(1);
});

test('valid-token events with invalid click IDs are retained without attribution', function (string $subid): void {
    $this->db->execute('DELETE FROM core.postback_requests');
    $app = \Slim\Factory\AppFactory::create();
    $app->get('/postback', $this->ctrl);
    $app->addRoutingMiddleware();
    $app->addErrorMiddleware(false, false, false);
    $app->add(new \App\Postback\RequestLogMiddleware(new \App\Shared\Postback\RequestLog($this->db)));
    $response = $app->handle(pbRequest(['subid' => $subid, 'token' => $this->offer->postbackToken, 'event' => 'registration', 'status' => 'pending', 'payout' => '0']));
    expect($response->getStatusCode())->toBe(202);
    expect(json_decode((string)$response->getBody(), true))->toBe(['ok' => true, 'attributed' => false, 'duplicate' => false, 'warning' => 'invalid click ID']);
    $row = $this->db->fetchOne('SELECT response_status, outcome, click_id, conversion_id FROM core.postback_requests');
    expect($row['response_status'])->toBe(202)->and($row['outcome'])->toBe('unattributed')->and($row['click_id'])->toBe($subid);
    $conversion = $this->db->fetchOne('SELECT * FROM core.conversions WHERE id = :id', ['id' => $row['conversion_id']]);
    expect($conversion['click_id'])->toBeNull()->and($conversion['campaign_id'])->toBeNull()->and($conversion['offer_id'])->toBe($this->offer->id)->and($conversion['event_type'])->toBe('registration');
})->with(['dollar remaining after substitution' => '$', 'partner garbage' => 'not-a-uuid', 'SQL syntax in input' => "' OR 1=1 --", 'invalid UUID character' => '00000000-0000-7000-8000-00000000000z']);

test('unattributed events deduplicate only stable identities and retain identity-free deliveries separately', function (): void {
    $base = ['subid' => '$', 'token' => $this->offer->postbackToken, 'event' => 'registration', 'status' => 'pending', 'payout' => '0'];
    foreach (range(1, 2) as $i) {
        $response = ($this->ctrl)(pbRequest($base + ['player_id' => 'player-1']), new Response());
        expect(json_decode((string)$response->getBody(), true)['duplicate'])->toBe($i === 2);
    }
    expect($this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(1);
    ($this->ctrl)(pbRequest($base), new Response());
    ($this->ctrl)(pbRequest($base), new Response());
    expect($this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(3);
    $response = ($this->ctrl)(pbRequest(array_replace($base, ['event' => 'deposit', 'request_id' => 'tx-1', 'amount' => '25'])), new Response());
    expect($response->getStatusCode())->toBe(202);
    $response = ($this->ctrl)(pbRequest(array_replace($base, ['event' => 'deposit', 'request_id' => 'tx-1', 'amount' => '25'])), new Response());
    expect(json_decode((string)$response->getBody(), true)['duplicate'])->toBeTrue();
    expect($this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(4);
});

test('missing and expired click IDs retain valid-token events without inventing campaign attribution', function (): void {
    foreach (['', '00000000-0000-7000-8000-000000000000'] as $subid) {
        $response = ($this->ctrl)(pbRequest(['token' => $this->offer->postbackToken, 'subid' => $subid, 'event' => 'registration']), new Response());
        expect($response->getStatusCode())->toBe(202);
    }
    expect($this->db->fetchScalar('SELECT count(*) FROM core.conversions WHERE campaign_id IS NULL AND click_id IS NULL'))->toBe(2);
});

test('unattributed transaction updates keep one conversion and the latest payout', function (): void {
    $base = ['subid' => '$', 'token' => $this->offer->postbackToken, 'event' => 'cpa', 'request_id' => 'tx-1', 'status' => 'pending', 'payout' => '5'];
    ($this->ctrl)(pbRequest($base), new Response());
    ($this->ctrl)(pbRequest(array_replace($base, ['status' => 'approved', 'payout' => '7'])), new Response());
    expect($this->db->fetchScalar('SELECT count(*) FROM core.conversions'))->toBe(1);
    $row = $this->db->fetchOne('SELECT status, payout FROM core.conversions');
    expect($row['status'])->toBe('approved')->and((float)$row['payout'])->toBe(7.0);
});
