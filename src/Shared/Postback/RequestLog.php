<?php

declare(strict_types=1);

namespace App\Shared\Postback;

use App\Shared\Db\Connection;
use App\Shared\RealIp;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class RequestLog
{
    public function __construct(private readonly Connection $db) {}

    public function begin(ServerRequestInterface $request, string $body, int $bytes, string $hash): string
    {
        $network = array_intersect_key($request->getServerParams(), array_flip(['REMOTE_ADDR', 'REMOTE_PORT', 'SERVER_ADDR', 'SERVER_PORT', 'SERVER_NAME', 'SERVER_PROTOCOL', 'HTTPS', 'REQUEST_SCHEME']));
        return (string)$this->db->fetchScalar(
            <<<'SQL'
                INSERT INTO core.postback_requests
                    (method, uri, protocol, headers, network, source_ip, peer_ip, request_body, request_bytes, request_sha256, request_truncated)
                VALUES (:method, :uri, :protocol, :headers::jsonb, :network::jsonb, :source_ip, :peer_ip, decode(:body, 'base64'), :bytes, :hash, :truncated)
                RETURNING id
            SQL,
            [
                'method' => $request->getMethod(), 'uri' => self::text((string)$request->getUri()),
                'protocol' => $request->getProtocolVersion(), 'headers' => self::json($request->getHeaders()),
                'network' => self::json($network), 'source_ip' => self::text(RealIp::from($request)),
                'peer_ip' => self::text((string)($network['REMOTE_ADDR'] ?? '')),
                'body' => base64_encode($body), 'bytes' => $bytes, 'hash' => $hash,
                'truncated' => strlen($body) < $bytes ? 'true' : 'false',
            ],
        );
    }

    public function complete(string $id, ResponseInterface $response, string $body, int $bytes, int $durationMs, RequestContext $context): void
    {
        $status = $response->getStatusCode();
        $this->db->execute(
            <<<'SQL'
                UPDATE core.postback_requests SET completed_at = clock_timestamp(),
                    response_status = :status, response_headers = :headers::jsonb,
                    response_body = decode(:body, 'base64'), response_bytes = :bytes,
                    response_truncated = :truncated, duration_ms = :duration,
                    outcome = :outcome, conversion_id = :conversion, offer_id = :offer,
                    campaign_id = :campaign, click_id = :click, event_type = :event, request_id = :request
                WHERE id = :id
            SQL,
            [
                'id' => $id, 'status' => $status, 'headers' => self::json($response->getHeaders()),
                'body' => base64_encode($body), 'bytes' => $bytes, 'duration' => $durationMs,
                'truncated' => strlen($body) < $bytes ? 'true' : 'false',
                'outcome' => $status >= 500 ? 'error' : ($status >= 400 ? 'rejected' : $context->outcome),
                'conversion' => $context->conversionId, 'offer' => $context->offerId, 'campaign' => $context->campaignId,
                'click' => $context->clickId !== null ? self::text($context->clickId) : null,
                'event' => $context->event !== null ? self::text($context->event) : null,
                'request' => $context->requestId !== null ? self::text($context->requestId) : null,
            ],
        );
    }

    private static function text(string $value): string
    {
        return mb_scrub(str_replace("\0", '\\0', $value), 'UTF-8');
    }

    /** @param array<mixed> $value */
    private static function json(array $value): string
    {
        // PostgreSQL jsonb cannot represent a NUL character in a string.
        return str_replace('\\u0000', '\\\\0', json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
