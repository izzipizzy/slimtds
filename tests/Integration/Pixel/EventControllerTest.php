<?php

declare(strict_types=1);

use App\Admin\Repository\CampaignRepository;
use App\Engine\VisitorResolver;
use App\Pixel\EventController;
use App\Shared\CampaignIdGenerator;
use App\Shared\Db\Connection;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

beforeEach(function (): void {
    $rawPdo = pdo();
    $rawPdo->exec('DELETE FROM stats.pixel_events_inbox');
    $rawPdo->exec('DELETE FROM stats.pixel_events');
    $rawPdo->exec('DELETE FROM stats.visitors_fingerprints');
    $rawPdo->exec('DELETE FROM core.campaigns');

    $this->db   = new Connection($rawPdo);
    $this->repo = new CampaignRepository($this->db, new CampaignIdGenerator());

    $this->ctrl = new EventController(
        $this->repo,
        new VisitorResolver($this->db),
        $this->db,
    );

    $this->camp = $this->repo->create(['name' => 'Pixel Test', 'slug' => 'px01', 'is_active' => '1']);
});

// ── helpers ────────────────────────────────────────────────────────────────

function pixelRequest(array $payload = []): \Psr\Http\Message\ServerRequestInterface
{
    $req  = (new ServerRequestFactory())->createServerRequest('POST', '/p/event');
    $json = json_encode($payload);
    $stream = (new \Slim\Psr7\Factory\StreamFactory())->createStream($json);
    return $req
        ->withHeader('Content-Type', 'application/json')
        ->withBody($stream);
}

// ── tests ──────────────────────────────────────────────────────────────────

test('missing c returns 400', function (): void {
    $req  = pixelRequest(['url' => 'https://example.com']);
    $resp = ($this->ctrl)($req, new Response());
    expect($resp->getStatusCode())->toBe(400);
});

test('empty c returns 400', function (): void {
    $req  = pixelRequest(['c' => '', 'url' => 'https://example.com']);
    $resp = ($this->ctrl)($req, new Response());
    expect($resp->getStatusCode())->toBe(400);
});

test('unknown slug returns 404', function (): void {
    $req  = pixelRequest(['c' => 'zzz999', 'url' => 'https://example.com']);
    $resp = ($this->ctrl)($req, new Response());
    expect($resp->getStatusCode())->toBe(404);
});

test('valid payload inserts row and returns 204', function (): void {
    $payload = [
        'c'    => 'px01',
        'url'  => 'https://example.com/page',
        'ref'  => null,
        'ua'   => 'Mozilla/5.0 TestBrowser',
        'lang' => 'en',
        'tz'   => 'UTC',
        'sw'   => 1920,
        'sh'   => 1080,
        'fp'   => 'testfp123',
        't'    => time(),
    ];

    $req  = pixelRequest($payload);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(204);

    // EventController writes to the inbox; enrichment happens async via inbox:flush.
    $row = $this->db->fetchOne(
        'SELECT payload FROM stats.pixel_events_inbox ORDER BY created_at DESC LIMIT 1',
    );
    expect($row)->not->toBeNull();
    $p = json_decode((string)$row['payload'], true);
    expect($p['campaign_id'])->toBe($this->camp->id);
    expect($p['event'])->toBe('pageview');
    expect($p['url'])->toBe('https://example.com/page');
    expect($p['fp'])->toBe('testfp123');
    expect((int)$p['sw'])->toBe(1920);
});

test('entry referer reaches the inbox payload as eref', function (): void {
    $req  = pixelRequest([
        'c'    => 'px01',
        'url'  => 'https://lander.example/page',
        'ref'  => 'https://lander.example/',
        'eref' => 'https://www.google.com/search?q=x',
        'fp'   => 'fperef',
    ]);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(204);

    $row = $this->db->fetchOne(
        'SELECT payload FROM stats.pixel_events_inbox ORDER BY created_at DESC LIMIT 1',
    );
    $p = json_decode((string)$row['payload'], true);
    // ref is the current page's referer, eref the visit's entry — kept apart.
    expect($p['ref'])->toBe('https://lander.example/');
    expect($p['eref'])->toBe('https://www.google.com/search?q=x');
});

test('an empty entry referer is stored as null, not an empty string', function (): void {
    // A same-host entry is normalised to '' by the client; it must not travel
    // further as a value, or the column would say "there was a source" when
    // there was none.
    $req = pixelRequest(['c' => 'px01', 'url' => 'https://lander.example/', 'eref' => '', 'fp' => 'fpempty']);
    ($this->ctrl)($req, new Response());

    $row = $this->db->fetchOne(
        'SELECT payload FROM stats.pixel_events_inbox ORDER BY created_at DESC LIMIT 1',
    );
    $p = json_decode((string)$row['payload'], true);
    expect($p['eref'])->toBeNull();
});

test('a payload from an older pixel without eref still works', function (): void {
    $req  = pixelRequest(['c' => 'px01', 'url' => 'https://lander.example/', 'fp' => 'fpold']);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(204);

    $row = $this->db->fetchOne(
        'SELECT payload FROM stats.pixel_events_inbox ORDER BY created_at DESC LIMIT 1',
    );
    $p = json_decode((string)$row['payload'], true);
    expect($p)->toHaveKey('eref');
    expect($p['eref'])->toBeNull();
});

test('new visitor gets Set-Cookie vu header', function (): void {
    $req  = pixelRequest(['c' => 'px01', 'url' => 'https://example.com', 'fp' => 'fpnew']);
    $resp = ($this->ctrl)($req, new Response());

    expect($resp->getStatusCode())->toBe(204);
    $cookie = $resp->getHeaderLine('Set-Cookie');
    expect($cookie)->toContain('vu=');
    expect($cookie)->toContain('Path=/');
});

// ── event name validation ───────────────────────────────────────────────────

test('well-formed custom event names are stored', function (string $name): void {
    $resp = ($this->ctrl)(pixelRequest(['c' => 'px01', 'event' => $name, 'fp' => 'fpok']), new Response());

    expect($resp->getStatusCode())->toBe(204);
    $row = $this->db->fetchOne('SELECT payload FROM stats.pixel_events_inbox LIMIT 1');
    expect(json_decode((string)$row['payload'], true)['event'])->toBe($name);
})->with(['pageview', 'add_to_cart', 'view:pricing', 'Lead', 'step-2.done', 'покупка', 'шаг_2', str_repeat('a', 64), str_repeat('я', 64)]);

test('missing or empty event falls back to pageview', function (array $extra): void {
    ($this->ctrl)(pixelRequest(['c' => 'px01', 'fp' => 'fpdef'] + $extra), new Response());

    $row = $this->db->fetchOne('SELECT payload FROM stats.pixel_events_inbox LIMIT 1');
    expect(json_decode((string)$row['payload'], true)['event'])->toBe('pageview');
})->with([[[]], [['event' => '']], [['event' => null]]]);

test('malformed event names are dropped with 204 and no cookie', function (mixed $name): void {
    $resp = ($this->ctrl)(pixelRequest(['c' => 'px01', 'event' => $name, 'fp' => 'fpbad']), new Response());

    expect($resp->getStatusCode())->toBe(204);
    expect($resp->getHeaderLine('Set-Cookie'))->toBe('');
    expect((int)$this->db->fetchOne('SELECT count(*) AS n FROM stats.pixel_events_inbox')['n'])->toBe(0);
})->with([
    "pageview'||DBMS_PIPE.RECEIVE_MESSAGE(CHR(98)||CHR(98)||CHR(98),15)||'",
    'if(now()=sysdate(),sleep(15),0)',
    "1 waitfor delay '0:0:15' -- ",
    "1'\"",
    '@@MB1tp',
    '-1 OR 2+94-94-1=0+0+0+1',
    'page view',
    '2fa_done',
    str_repeat('я', 65),
    '<script>alert(1)</script>',
    str_repeat('a', 65),
    [['nested']],
    42,
]);

test('an unknown campaign still gets 404 even with a malformed event', function (): void {
    $resp = ($this->ctrl)(pixelRequest(['c' => 'zzz999', 'event' => 'sleep(15)']), new Response());
    expect($resp->getStatusCode())->toBe(404);
});
