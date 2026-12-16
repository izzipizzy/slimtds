<?php

declare(strict_types=1);

namespace App\Shared\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The client IP for security decisions: login and MCP rate limits, the auth
 * audit log. Unlike App\Shared\RealIp it never reads a request header.
 *
 * Behind Cloudflare REMOTE_ADDR is the CF edge, not the client: FrankenPHP
 * does not rewrite it from `trusted_proxies` / `client_ip_headers`. Caddy
 * does resolve the real client into the `{client_ip}` placeholder, honouring
 * `trusted_proxies`, and every Caddyfile passes it to PHP as a server
 * variable:
 *
 *     php_server {
 *         env SLIMTDS_CLIENT_IP {client_ip}
 *     }
 *
 * A server variable cannot be set by the client (headers arrive as HTTP_*),
 * and a request that does not come through a trusted proxy gets the TCP peer.
 * Without the variable (tests, a Caddyfile missing the line) this falls back
 * to REMOTE_ADDR, which is never worse than before.
 */
final class ClientIp
{
    public const string SERVER_VAR = 'SLIMTDS_CLIENT_IP';

    public static function from(ServerRequestInterface $request): string
    {
        $server = $request->getServerParams();

        foreach ([self::SERVER_VAR, 'REMOTE_ADDR'] as $key) {
            $ip = $server[$key] ?? null;
            if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }

        return '';
    }
}
