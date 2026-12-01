<?php

declare(strict_types=1);

use App\Admin\Repository\PostbackRequestRepository;
use App\Postback\RequestLogMiddleware;
use App\Shared\Db\Connection;
use App\Shared\Postback\RequestLog;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;

beforeEach(function (): void {
    $this->db = new Connection(pdo());
    $this->db->execute('DELETE FROM core.postback_requests');
    $this->app = AppFactory::create();
    $this->app->post('/postback', static function ($request, $response) {
        $response->getBody()->write((string)$request->getBody());
        return $response->withHeader('X-Reply', 'yes')->withStatus(400);
    });
    $this->app->addRoutingMiddleware();
    $this->app->addBodyParsingMiddleware();
    $this->app->addErrorMiddleware(false, false, false);
    $this->app->add(new RequestLogMiddleware(new RequestLog($this->db)));
});

test('journal retains exact body, headers, both IPs and actual response for rejected request', function (): void {
    $body = " {\"token\": \"secret\", \"a\":1}\n";
    $request = (new ServerRequestFactory())->createServerRequest('POST', 'https://tds.example/postback?token=secret', ['REMOTE_ADDR' => '10.0.0.2', 'REMOTE_PORT' => '3456', 'ENV_SECRET' => 'must-not-log'])
        ->withHeader('Content-Type', 'application/json')->withHeader('CF-Connecting-IP', '1.2.3.4')->withHeader('X-Test', ['one', 'two'])
        ->withBody((new StreamFactory())->createStream($body));
    $response = $this->app->handle($request);
    expect((string)$response->getBody())->toBe($body);
    $row = $this->db->fetchOne("SELECT *, encode(request_body, 'base64') AS raw, encode(response_body, 'base64') AS reply FROM core.postback_requests");
    expect(base64_decode($row['raw']))->toBe($body)->and(base64_decode($row['reply']))->toBe($body)
        ->and($row['request_sha256'])->toBe(hash('sha256', $body))->and($row['source_ip'])->toBe('1.2.3.4')->and($row['peer_ip'])->toBe('10.0.0.2')
        ->and($row['response_status'])->toBe(400)->and($row['outcome'])->toBe('rejected')->and($row['network'])->not->toContain('must-not-log');
    expect(json_decode($row['headers'], true)['X-Test'])->toBe(['one', 'two']);
});

test('wrong method and handled exceptions also have response logs', function (): void {
    $this->app->get('/postback', static function (): never { throw new RuntimeException('failure'); });
    $request = (new ServerRequestFactory())->createServerRequest('DELETE', '/postback');
    expect($this->app->handle($request)->getStatusCode())->toBe(405);
    expect($this->app->handle($request->withMethod('GET'))->getStatusCode())->toBe(500);
    $rows = $this->db->fetchAll('SELECT response_status, outcome FROM core.postback_requests ORDER BY received_at');
    expect($rows)->toBe([['response_status' => 405, 'outcome' => 'rejected'], ['response_status' => 500, 'outcome' => 'error']]);
});

test('binary and oversized bodies retain bounded prefix without changing downstream body', function (): void {
    $body = "\0\xff" . str_repeat('a', RequestLogMiddleware::REQUEST_LIMIT + 10);
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/postback')->withBody((new StreamFactory())->createStream($body));
    expect((string)$this->app->handle($request)->getBody())->toBe($body);
    $row = $this->db->fetchOne('SELECT octet_length(request_body) AS req, octet_length(response_body) AS resp, request_bytes, response_bytes, request_truncated, response_truncated, request_sha256 FROM core.postback_requests');
    expect($row['req'])->toBe(RequestLogMiddleware::REQUEST_LIMIT)->and($row['resp'])->toBe(RequestLogMiddleware::RESPONSE_LIMIT)
        ->and($row['request_bytes'])->toBe(strlen($body))->and($row['response_bytes'])->toBe(strlen($body))
        ->and($row['request_truncated'])->toBeTrue()->and($row['response_truncated'])->toBeTrue()->and($row['request_sha256'])->toBe(hash('sha256', $body));
});

test('non-postback routes do not create logs and request metadata is not shared', function (): void {
    $this->app->get('/other', static fn ($req, $res) => $res);
    $factory = new ServerRequestFactory();
    $this->app->get('/postback', static function ($req, $res) {
        $context = $req->getAttribute('postback_log');
        $context->clickId = $req->getHeaderLine('X-Click') ?: null;
        return $res;
    });
    $this->app->handle($factory->createServerRequest('GET', '/other'));
    expect($this->db->fetchScalar('SELECT count(*) FROM core.postback_requests'))->toBe(0);
    $this->app->handle($factory->createServerRequest('GET', '/postback')->withHeader('X-Click', 'first'));
    $this->app->handle($factory->createServerRequest('GET', '/postback'));
    expect(array_column($this->db->fetchAll('SELECT click_id FROM core.postback_requests ORDER BY received_at'), 'click_id'))->toBe(['first', null]);
});

test('journal failure leaves business response intact', function (): void {
    $this->db->execute('ALTER TABLE core.postback_requests RENAME TO postback_requests_unavailable');
    try {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/postback')->withBody((new StreamFactory())->createStream('hello'));
        $response = $this->app->handle($request);
        expect($response->getStatusCode())->toBe(400)->and((string)$response->getBody())->toBe('hello');
    } finally { $this->db->execute('ALTER TABLE core.postback_requests_unavailable RENAME TO postback_requests'); }
});

test('repository search uses literal substrings and lists metadata only', function (): void {
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/postback', ['REMOTE_ADDR' => '192.0.2.7']);
    $this->app->handle($request);
    $repo = new PostbackRequestRepository($this->db);
    $result = $repo->page(1, ['q' => '192.0.2', 'outcome' => 'rejected']);
    expect($result['total'])->toBe(1)->and($result['items'][0])->not->toHaveKey('request_body');
    expect($repo->page(1, ['q' => '%'])['total'])->toBe(0)->and($repo->find('not-a-uuid'))->toBeNull();
});

test('encoded endpoint spelling is logged with the original URI', function (): void {
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/post%62ack?x=1');
    expect($this->app->handle($request)->getStatusCode())->toBe(400);
    expect($this->db->fetchScalar('SELECT uri FROM core.postback_requests'))->toBe('/post%62ack?x=1');
});
