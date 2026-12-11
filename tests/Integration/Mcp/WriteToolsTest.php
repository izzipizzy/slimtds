<?php

declare(strict_types=1);

use App\Admin\Form\CampaignForm;
use App\Admin\Form\OfferForm;
use App\Admin\Repository\CampaignRepository;
use App\Admin\Repository\ClickRepository;
use App\Admin\Repository\FlowRepository;
use App\Admin\Repository\OfferRepository;
use App\Mcp\JsonRpcDispatcher;
use App\Mcp\McpAccess;
use App\Mcp\McpController;
use App\Mcp\PromptRegistry;
use App\Mcp\ReportFilters;
use App\Mcp\Tool\CreateCampaignTool;
use App\Mcp\Tool\CreateOfferTool;
use App\Mcp\Tool\GetCampaignTool;
use App\Mcp\Tool\ListOffersTool;
use App\Mcp\Tool\ToolError;
use App\Mcp\Tool\UpdateFlowOffersTool;
use App\Mcp\Tool\UpdateOfferTool;
use App\Mcp\Tool\WriteSupport;
use App\Mcp\ToolRegistry;
use App\Mcp\WriteKeyService;
use App\Shared\CampaignIdGenerator;
use App\Shared\Db\Connection;

const MCPW_CAMPAIGN = '00000000-0000-7000-8000-00000000b001';
const MCPW_FLOW     = '00000000-0000-7000-8000-00000000b002';
const MCPW_OFFER_A  = '00000000-0000-7000-8000-00000000b003';
const MCPW_OFFER_B  = '00000000-0000-7000-8000-00000000b004';

beforeEach(function (): void {
    $db = $this->db = new Connection(pdo());
    $db->execute('DELETE FROM core.mcp_write_log');
    $db->execute('DELETE FROM core.mcp_write_keys');
    $db->execute("DELETE FROM core.campaigns WHERE id = :id OR name LIKE 'mcpw %'", ['id' => MCPW_CAMPAIGN]);
    $db->execute("DELETE FROM core.offers WHERE id IN (:a, :b) OR name LIKE 'mcpw %'", ['a' => MCPW_OFFER_A, 'b' => MCPW_OFFER_B]);
    $db->execute("INSERT INTO core.campaigns (id, slug, name, is_active) VALUES (:id, 'mcpwtst', 'mcpw campaign', true)", ['id' => MCPW_CAMPAIGN]);
    foreach ([MCPW_OFFER_A => 'mcpw A', MCPW_OFFER_B => 'mcpw B'] as $id => $name) {
        $db->execute("INSERT INTO core.offers (id, name, url, is_active, payout_default) VALUES (:id, :n, 'https://offer.test/?c={click_id}', true, 5)", ['id' => $id, 'n' => $name]);
    }
    $db->execute(
        "INSERT INTO core.flows (id, campaign_id, name, filters, target_type, target_offers, schema_id, schema_config, weight, position, is_active)
         VALUES (:id, :c, 'main', '[[{\"field\":\"country\",\"op\":\"in\",\"value\":[\"AR\"]}]]', 'offers', :to::jsonb, 2, '{\"note\":1}', 70, 1, true)",
        ['id' => MCPW_FLOW, 'c' => MCPW_CAMPAIGN, 'to' => json_encode([['offer_id' => MCPW_OFFER_A, 'weight' => 100]])],
    );

    $campaigns = new CampaignRepository($db, new CampaignIdGenerator());
    $offers = new OfferRepository($db);
    $flows = new FlowRepository($db);
    $support = new WriteSupport($offers);
    $filters = new ReportFilters($campaigns, new ClickRepository($db));
    $this->offers = $offers;
    $this->flows = $flows;
    $this->createCampaign = new CreateCampaignTool(new CampaignForm($campaigns, new CampaignIdGenerator()), $campaigns);
    $this->createOffer = new CreateOfferTool(new OfferForm(), $offers);
    $this->updateOffer = new UpdateOfferTool(new OfferForm(), $offers, $support);
    $this->updateFlow = new UpdateFlowOffersTool($filters, $flows, $support);
    $this->listOffers = new ListOffersTool($offers);
    $this->getCampaign = new GetCampaignTool($filters, $campaigns, $flows, $offers);
});

// ── create_campaign ───────────────────────────────────────────────────────

test('create_campaign makes an active campaign with a generated slug and returns its link', function (): void {
    $r = $this->createCampaign->call(['name' => 'mcpw new']);
    expect($r['slug'])->toMatch('/^[1-9A-HJ-NP-Za-km-z]{6}$/');
    expect($r['url'])->toEndWith('/' . $r['slug']);
    expect($r['is_active'])->toBeTrue();
    expect($r['trash_mode'])->toBe('blank page (200)');
});

test('create_campaign takes a custom slug and trash mode with url', function (): void {
    $r = $this->createCampaign->call(['name' => 'mcpw custom', 'slug' => 'xbetCpa1', 'trash_mode' => 1, 'trash_url' => 'https://trash.test/', 'is_active' => false]);
    expect($r['slug'])->toBe('xbetCpa1');
    expect($r['is_active'])->toBeFalse();
    expect($r['trash_mode'])->toBe('302 redirect to trash_url');
});

test('create_campaign explains the slug rule when a hyphen is used', function (): void {
    expect(fn () => $this->createCampaign->call(['name' => 'mcpw bad', 'slug' => '1xbet-cpa']))
        ->toThrow(ToolError::class, '^[a-zA-Z0-9]{3,16}$');
});

test('create_campaign refuses a taken slug and a redirect mode without url', function (): void {
    expect(fn () => $this->createCampaign->call(['name' => 'mcpw dup', 'slug' => 'mcpwtst']))->toThrow(ToolError::class, 'already used');
    expect(fn () => $this->createCampaign->call(['name' => 'mcpw nourl', 'trash_mode' => 1]))->toThrow(ToolError::class, 'trash_url');
    expect(fn () => $this->createCampaign->call(['name' => 'mcpw str', 'trash_mode' => '1']))->toThrow(ToolError::class, 'integer');
});

// ── create_offer / update_offer ───────────────────────────────────────────

test('create_offer saves an active offer with payout and postbacks', function (): void {
    $r = $this->createOffer->call([
        'name' => 'mcpw new offer', 'url' => 'https://aff.test/?sub={click_id}', 'payout' => 12.5, 'currency' => 'EUR',
        'postback_urls' => ['https://pb.test/?id={click_id}&p={payout}'],
    ]);
    expect($r)->toMatchArray([
        'name' => 'mcpw new offer', 'payout' => 12.5, 'currency' => 'EUR', 'is_active' => true,
        'postback_urls' => ['https://pb.test/?id={click_id}&p={payout}'], 'used_in_flows' => 0,
    ]);
    expect($this->offers->findById($r['id']))->not->toBeNull();
});

test('create_offer rejects a bad url, currency and postback', function (): void {
    expect(fn () => $this->createOffer->call(['name' => 'mcpw x', 'url' => 'not a url']))->toThrow(ToolError::class, 'http');
    expect(fn () => $this->createOffer->call(['name' => 'mcpw x', 'url' => 'https://a.test/', 'currency' => 'usd']))->toThrow(ToolError::class, 'currency');
    expect(fn () => $this->createOffer->call(['name' => 'mcpw x', 'url' => 'https://a.test/', 'postback_urls' => ["https://a.test/\nhttps://b.test/"]]))->toThrow(ToolError::class, 'single-line');
    expect(fn () => $this->createOffer->call(['name' => 'mcpw x', 'url' => 'https://a.test/', 'payout' => '5']))->toThrow(ToolError::class, 'number');
});

test('update_offer changes only the fields given and keeps the postback token', function (): void {
    $before = $this->offers->findById(MCPW_OFFER_A);
    $r = $this->updateOffer->call(['offer' => MCPW_OFFER_A, 'url' => 'https://new.test/?c={click_id}', 'is_active' => false]);
    expect($r)->toMatchArray(['name' => 'mcpw A', 'url' => 'https://new.test/?c={click_id}', 'payout' => 5.0, 'is_active' => false, 'used_in_flows' => 1]);
    $after = $this->offers->findById(MCPW_OFFER_A);
    expect($after->postbackToken)->toBe($before->postbackToken);
    expect($after->currency)->toBe($before->currency);
});

test('update_offer finds an offer by unique name, clears payout with null, and replaces postbacks', function (): void {
    $this->updateOffer->call(['offer' => 'mcpw B', 'postback_urls' => ['https://pb.test/1', 'https://pb.test/2']]);
    $r = $this->updateOffer->call(['offer' => 'mcpw B', 'payout' => null, 'postback_urls' => []]);
    expect($r['payout'])->toBeNull();
    expect($r['postback_urls'])->toBe([]);
});

test('update_offer refuses an ambiguous name, an unknown offer and an empty change', function (): void {
    $this->db->execute("INSERT INTO core.offers (name, url) VALUES ('mcpw A', 'https://dup.test/')");
    expect(fn () => $this->updateOffer->call(['offer' => 'mcpw A', 'is_active' => true]))->toThrow(ToolError::class, 'Pass the offer id');
    expect(fn () => $this->updateOffer->call(['offer' => 'mcpw nope', 'is_active' => true]))->toThrow(ToolError::class, 'list_offers');
    expect(fn () => $this->updateOffer->call(['offer' => MCPW_OFFER_B]))->toThrow(ToolError::class, 'Nothing to change');
});

// ── update_flow_offers ────────────────────────────────────────────────────

test('update_flow_offers replaces the rotation and schema and keeps the rest of the flow', function (): void {
    $r = $this->updateFlow->call([
        'campaign' => 'mcpwtst', 'flow' => 'main', 'schema_id' => 16,
        'offers' => [['offer' => MCPW_OFFER_A, 'weight' => 30], ['offer' => 'mcpw B', 'weight' => 70]],
    ]);
    expect($r['schema_id'])->toBe(16);
    expect($r['offers'])->toBe([
        ['offer_id' => MCPW_OFFER_A, 'name' => 'mcpw A', 'weight' => 30],
        ['offer_id' => MCPW_OFFER_B, 'name' => 'mcpw B', 'weight' => 70],
    ]);
    expect($r)->not->toHaveKey('warnings');
    $flow = $this->flows->findById(MCPW_FLOW);
    expect($flow->filters)->toEqual([[['field' => 'country', 'op' => 'in', 'value' => ['AR']]]]);
    expect($flow->schemaConfig)->toBe(['note' => 1]);
    expect($flow->weight)->toBe(70);
    expect($flow->stickyOffer)->toBeNull();
    expect($flow->isActive)->toBeTrue();
});

test('update_flow_offers keeps the schema when omitted and warns about inactive offers and odd sums', function (): void {
    $this->db->execute('UPDATE core.offers SET is_active = false WHERE id = :id', ['id' => MCPW_OFFER_B]);
    $r = $this->updateFlow->call(['campaign' => MCPW_CAMPAIGN, 'flow' => MCPW_FLOW, 'offers' => [['offer' => MCPW_OFFER_B, 'weight' => 50]]]);
    expect($r['schema_id'])->toBe(2);
    expect($r['warnings'])->toHaveCount(2);
});

test('update_flow_offers validates offers, weights, schema and the flow', function (): void {
    $call = fn (array $over) => $this->updateFlow->call($over + ['campaign' => 'mcpwtst', 'flow' => 'main', 'offers' => [['offer' => MCPW_OFFER_A, 'weight' => 100]]]);
    expect(fn () => $call(['offers' => []]))->toThrow(ToolError::class, 'list of 1');
    expect(fn () => $call(['offers' => [['offer' => MCPW_OFFER_A, 'weight' => 0]]]))->toThrow(ToolError::class, 'above 0');
    expect(fn () => $call(['offers' => [['offer' => MCPW_OFFER_A, 'weight' => 101]]]))->toThrow(ToolError::class, '0-100');
    expect(fn () => $call(['offers' => [['offer' => MCPW_OFFER_A, 'weight' => 50], ['offer' => 'mcpw A', 'weight' => 50]]]))->toThrow(ToolError::class, 'twice');
    expect(fn () => $call(['schema_id' => 9]))->toThrow(ToolError::class, 'schema_id');
    expect(fn () => $call(['flow' => 'other']))->toThrow(ToolError::class, 'No flow');
    expect(fn () => $call(['campaign' => 'nosuchcamp']))->toThrow(ToolError::class, 'No campaign');
    expect($this->flows->findById(MCPW_FLOW)->targetOffers)->toEqual([['offer_id' => MCPW_OFFER_A, 'weight' => 100]]);
});

// ── lookups the write tools rely on ───────────────────────────────────────

test('list_offers and get_campaign expose the ids the write tools take', function (): void {
    $list = $this->listOffers->call(['search' => 'mcpw']);
    expect(array_column($list['offers'], 'id'))->toContain(MCPW_OFFER_A, MCPW_OFFER_B);
    $c = $this->getCampaign->call(['campaign' => 'mcpwtst']);
    expect($c['flows'][0]['id'])->toBe(MCPW_FLOW);
    expect($c['flows'][0]['schema_id'])->toBe(2);
    expect($c['flows'][0]['offers'][0])->toBe(['offer_id' => MCPW_OFFER_A, 'offer' => 'mcpw A', 'weight' => 100]);
});

// ── through the dispatcher with the production guards ─────────────────────

test('a write call commits together with its log row; a failed one leaves neither', function (): void {
    $writeKeys = new WriteKeyService($this->db);
    $d = new JsonRpcDispatcher(
        new ToolRegistry($this->updateOffer),
        new PromptRegistry(),
        'test',
        McpController::readOnlyGuard($this->db),
        McpController::writeGuard($this->db, $writeKeys),
    );
    $access = McpAccess::writeKey('00000000-0000-7000-8000-00000000b0ff', 'sync', ['update_offer']);
    $call = fn (array $args) => $d->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_offer', 'arguments' => $args]]), $access);

    $ok = $call(['offer' => MCPW_OFFER_A, 'payout' => 9]);
    expect($ok['result']['isError'])->toBeFalse();
    $log = $writeKeys->recentLog();
    expect($log)->toHaveCount(1);
    expect($log[0]['tool'])->toBe('update_offer');
    expect($log[0]['key_name'])->toBe('sync');
    expect(json_decode($log[0]['arguments'], true))->toBe(['offer' => MCPW_OFFER_A, 'payout' => 9]);

    $bad = $call(['offer' => MCPW_OFFER_A, 'url' => 'nope']);
    expect($bad['result']['isError'])->toBeTrue();
    expect($writeKeys->recentLog())->toHaveCount(1);
    expect($this->offers->findById(MCPW_OFFER_A)->payoutDefault)->toBe('9.00');

    // The read key cannot call it at all.
    $denied = $d->handle(json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_offer', 'arguments' => ['offer' => MCPW_OFFER_A, 'payout' => 1]]]), McpAccess::readKey());
    expect($denied['error']['code'])->toBe(-32602);
    expect($this->offers->findById(MCPW_OFFER_A)->payoutDefault)->toBe('9.00');
});

// ── review fixes: unsafe URLs, curl proxy, tracking, row locks ────────────

test('write tools take only http(s) urls', function (): void {
    expect(fn () => $this->createOffer->call(['name' => 'mcpw f', 'url' => 'file:///etc/passwd']))->toThrow(ToolError::class, 'http');
    expect(fn () => $this->createOffer->call(['name' => 'mcpw f', 'url' => 'https://a.test/', 'postback_urls' => ['gopher://internal:70/']]))->toThrow(ToolError::class, 'http');
    expect(fn () => $this->updateOffer->call(['offer' => MCPW_OFFER_A, 'url' => 'file:///app/.env']))->toThrow(ToolError::class, 'http');
    expect(fn () => $this->createCampaign->call(['name' => 'mcpw t', 'trash_mode' => 1, 'trash_url' => 'ftp://x.test/']))->toThrow(ToolError::class, 'http');
    expect($this->createCampaign->call(['name' => 'mcpw t', 'trash_mode' => 1, 'trash_url' => '{offer:mcpw A}'])['slug'])->not->toBe('');
});

test('curl proxy cannot be chosen, and an offer a curl-proxy flow rotates keeps its url', function (): void {
    expect(fn () => $this->updateFlow->call(['campaign' => 'mcpwtst', 'flow' => 'main', 'schema_id' => 12, 'offers' => [['offer' => MCPW_OFFER_A, 'weight' => 100]]]))
        ->toThrow(ToolError::class, 'schema_id');
    $this->db->execute('UPDATE core.flows SET schema_id = 12 WHERE id = :id', ['id' => MCPW_FLOW]);
    expect(fn () => $this->updateOffer->call(['offer' => MCPW_OFFER_A, 'url' => 'http://169.254.169.254/latest/']))->toThrow(ToolError::class, 'curl-proxy');
    // Other fields of that offer can still change.
    expect($this->updateOffer->call(['offer' => MCPW_OFFER_A, 'payout' => 7])['payout'])->toBe(7.0);
});

test('update_offer validates a new url against the tracking setup the offer keeps', function (): void {
    $this->db->execute(
        "UPDATE core.offers SET tracking = :t::jsonb WHERE id = :id",
        ['id' => MCPW_OFFER_B, 't' => json_encode(['profile' => 'keitaro', 'params' => ['external_id' => 'click_id', 'sub_id_1' => 'lander_domain']])],
    );
    expect(fn () => $this->updateOffer->call(['offer' => MCPW_OFFER_B, 'url' => 'https://partner.test/p?external_id=fixed']))
        ->toThrow(ToolError::class, 'click id');
    $ok = $this->updateOffer->call(['offer' => MCPW_OFFER_B, 'url' => 'https://partner.test/p?x=1']);
    expect($ok['url'])->toBe('https://partner.test/p?x=1');
    expect($this->offers->findById(MCPW_OFFER_B)->tracking)->toEqual(['profile' => 'keitaro', 'params' => ['external_id' => 'click_id', 'sub_id_1' => 'lander_domain']]);
});

test('lockForUpdate takes the row lock at read time, before any update', function (): void {
    // The tools call lockForUpdate before reading what they write back; this
    // proves the read itself locks, which a plain SELECT followed by UPDATE
    // would not (the update alone takes its lock only at write time).
    $other = new PDO($_ENV['DB_DSN'] ?? 'pgsql:host=db;port=5432;dbname=slimtds', $_ENV['DB_USER'] ?? 'slimtds', $_ENV['DB_PASSWORD'] ?? 'slimtds', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $locked = function (string $table, string $id) use ($other): bool {
        try {
            $other->exec("SELECT 1 FROM {$table} WHERE id = '{$id}' FOR UPDATE NOWAIT");
            return false;
        } catch (PDOException $e) {
            return $e->getCode() === '55P03';
        }
    };
    expect($locked('core.offers', MCPW_OFFER_A))->toBeFalse();

    $this->db->pdo->beginTransaction();
    try {
        expect($this->offers->lockForUpdate(MCPW_OFFER_A)?->id)->toBe(MCPW_OFFER_A);
        expect($this->flows->lockForUpdate(MCPW_FLOW)?->id)->toBe(MCPW_FLOW);
        expect($locked('core.offers', MCPW_OFFER_A))->toBeTrue();
        expect($locked('core.flows', MCPW_FLOW))->toBeTrue();
        expect($locked('core.offers', MCPW_OFFER_B))->toBeFalse();
    } finally {
        $this->db->pdo->rollBack();
    }
});

test('a curl-proxy flow cannot get new offers without switching schema', function (): void {
    $this->db->execute('UPDATE core.flows SET schema_id = 12 WHERE id = :id', ['id' => MCPW_FLOW]);
    foreach ([[], ['schema_id' => null]] as $extra) {
        expect(fn () => $this->updateFlow->call(['campaign' => 'mcpwtst', 'flow' => 'main', 'offers' => [['offer' => MCPW_OFFER_B, 'weight' => 100]]] + $extra))
            ->toThrow(ToolError::class, 'schema 12');
    }
    expect($this->flows->findById(MCPW_FLOW)->targetOffers)->toEqual([['offer_id' => MCPW_OFFER_A, 'weight' => 100]]);
    // Switching it to a supported schema in the same call is allowed.
    $r = $this->updateFlow->call(['campaign' => 'mcpwtst', 'flow' => 'main', 'schema_id' => 2, 'offers' => [['offer' => MCPW_OFFER_B, 'weight' => 100]]]);
    expect($r['schema_id'])->toBe(2);
});

test('an upper-case offer reference in a curl-proxy flow still protects the offer url', function (): void {
    $this->db->execute(
        'UPDATE core.flows SET schema_id = 12, target_offers = :to::jsonb WHERE id = :id',
        ['id' => MCPW_FLOW, 'to' => json_encode([['offer_id' => strtoupper(MCPW_OFFER_B), 'weight' => 100]])],
    );
    expect(fn () => $this->updateOffer->call(['offer' => MCPW_OFFER_B, 'url' => 'http://169.254.169.254/latest/meta-data/']))
        ->toThrow(ToolError::class, 'curl-proxy');
});
