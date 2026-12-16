<?php

declare(strict_types=1);

use App\Shared\Http\ClientIp;
use Slim\Psr7\Factory\ServerRequestFactory;

function clientIpRequest(array $server, array $headers = []): \Psr\Http\Message\ServerRequestInterface
{
    $req = (new ServerRequestFactory())->createServerRequest('POST', '/admin/login', $server);
    foreach ($headers as $name => $value) {
        $req = $req->withHeader($name, $value);
    }
    return $req;
}

test('prefers the client IP Caddy resolved over the proxy peer', function (): void {
    // Behind Cloudflare: REMOTE_ADDR is the CF edge.
    $req = clientIpRequest(['REMOTE_ADDR' => '172.68.26.62', ClientIp::SERVER_VAR => '203.0.113.7']);
    expect(ClientIp::from($req))->toBe('203.0.113.7');
});

test('falls back to REMOTE_ADDR without the server variable', function (): void {
    expect(ClientIp::from(clientIpRequest(['REMOTE_ADDR' => '10.0.0.1'])))->toBe('10.0.0.1');
});

test('an invalid server variable falls back to REMOTE_ADDR', function (): void {
    $req = clientIpRequest(['REMOTE_ADDR' => '10.0.0.1', ClientIp::SERVER_VAR => 'not-an-ip']);
    expect(ClientIp::from($req))->toBe('10.0.0.1');
});

test('request headers never choose the IP', function (): void {
    $req = clientIpRequest(['REMOTE_ADDR' => '10.0.0.1'], [
        'CF-Connecting-IP' => '1.1.1.1',
        'X-Real-IP'        => '1.1.1.2',
        'X-Forwarded-For'  => '1.1.1.3',
        'Slimtds-Client-Ip' => '1.1.1.4',
    ]);
    expect(ClientIp::from($req))->toBe('10.0.0.1');
});

test('empty when nothing usable is known', function (): void {
    expect(ClientIp::from(clientIpRequest([])))->toBe('');
});
