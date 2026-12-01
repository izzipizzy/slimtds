<?php

declare(strict_types=1);

namespace App\Postback;

use App\Shared\Postback\RequestContext;
use App\Shared\Postback\RequestLog;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Factory\StreamFactory;

/** Outside Slim's error handler so even rejected requests retain the actual response. */
final class RequestLogMiddleware implements MiddlewareInterface
{
    public const REQUEST_LIMIT = 1048576;
    public const RESPONSE_LIMIT = 65536;

    public function __construct(private readonly RequestLog $log) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (rtrim(rawurldecode($request->getUri()->getPath()), '/') !== '/postback') return $handler->handle($request);

        $started = hrtime(true);
        $context = new RequestContext();
        $request = $request->withAttribute('postback_log', $context);
        $id = null;
        try {
            [$body, $bytes, $hash, $stream] = $this->snapshot($request->getBody(), self::REQUEST_LIMIT);
            $request = $request->withBody($stream);
            $id = $this->log->begin($request, $body, $bytes, $hash);
            $context->requestLogId = $id;
        } catch (\Throwable) {
            error_log('Postback request log could not be started');
        }

        $response = $handler->handle($request);
        if ($id !== null) {
            try {
                [$body, $bytes, , $stream] = $this->snapshot($response->getBody(), self::RESPONSE_LIMIT);
                $response = $response->withBody($stream);
                $this->log->complete($id, $response, $body, $bytes, (int)min(2147483647, (hrtime(true) - $started) / 1e6), $context);
            } catch (\Throwable) {
                error_log('Postback response log could not be completed');
            }
        }
        return $response;
    }

    /** @return array{string,int,string,StreamInterface} */
    private function snapshot(StreamInterface $source, int $limit): array
    {
        $target = (new StreamFactory())->createStreamFromResource(fopen('php://temp/maxmemory:1048576', 'w+b'));
        $position = $source->isSeekable() ? $source->tell() : null;
        if ($position !== null) $source->rewind();
        $captured = '';
        $bytes = 0;
        $hash = hash_init('sha256');
        while (!$source->eof()) {
            $chunk = $source->read(8192);
            if ($chunk === '') break;
            $bytes += strlen($chunk);
            hash_update($hash, $chunk);
            if (strlen($captured) < $limit) $captured .= substr($chunk, 0, $limit - strlen($captured));
            $target->write($chunk);
        }
        if ($position !== null) $source->seek($position);
        $target->rewind();
        return [$captured, $bytes, hash_final($hash), $target];
    }
}
