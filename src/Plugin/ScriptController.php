<?php

declare(strict_types=1);

namespace App\Plugin;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ScriptController
{
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $path = dirname(__DIR__, 2) . '/public/plugins.js';
        if (!is_file($path)) return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
        $response->getBody()->write((string)file_get_contents($path));
        return $response->withHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->withHeader('Cache-Control', 'public, max-age=300')->withHeader('Access-Control-Allow-Origin', '*');
    }
}
