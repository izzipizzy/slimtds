<?php

declare(strict_types=1);

namespace App\Plugin;

use App\Admin\Repository\SettingsRepository;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Stream;

final class HtmlPluginInjector
{
    public static function inject(ResponseInterface $response, SettingsRepository $settings, string $loaderUrl): ResponseInterface
    {
        if ($response->getStatusCode() !== 200 || !str_starts_with(strtolower($response->getHeaderLine('Content-Type')), 'text/html')
            || !PluginRegistry::enabled($settings)) return $response;
        $body = (string)$response->getBody();
        // Standalone loader: no pixel, campaign, tracking or recording dependency.
        if (str_contains($body, 'data-slim-plugins')) return $response;
        $canonicalOrigin = rtrim((string)($_ENV['APP_URL'] ?? ''), '/');
        if ($canonicalOrigin !== '') $loaderUrl = $canonicalOrigin . '/plugins.js';
        $tag = '<script defer src="' . htmlspecialchars($loaderUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" data-slim-plugins></script>';
        $pos = strripos($body, '</body>');
        $body = $pos === false ? $body . $tag : substr_replace($body, $tag, $pos, 0);
        $stream = new Stream(fopen('php://temp', 'r+'));
        $stream->write($body);
        $stream->rewind();
        return $response->withBody($stream)->withoutHeader('Content-Length')->withoutHeader('ETag');
    }
}
