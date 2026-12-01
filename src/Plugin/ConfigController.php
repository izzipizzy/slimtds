<?php

declare(strict_types=1);

namespace App\Plugin;

use App\Admin\Repository\SettingsRepository;
use App\Admin\Repository\CampaignRepository;
use App\Engine\Context;
use App\Engine\GeoLookup;
use App\Shared\RealIp;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ConfigController
{
    public function __construct(private readonly SettingsRepository $settings, private readonly GeoLookup $geo, private readonly CampaignRepository $campaigns) {}

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $plugins = PluginRegistry::enabled($this->settings);
        if (isset($plugins['conversion'])) {
            $slug=$request->getQueryParams()['c']??null;
            $campaign=is_string($slug)&&preg_match('/^[a-zA-Z0-9_-]{1,128}$/D',$slug)?$this->campaigns->findBySlug($slug):null;
            if (!$campaign?->isActive || !$campaign->conversionPopups) unset($plugins['conversion']);
        }
        if (isset($plugins['conversion'])) {
            $ctx = new Context(RealIp::from($request), $request->getHeaderLine('User-Agent'), '', time());
            try {
                $this->geo->lookup($ctx);
            } catch (\Throwable) {
                // Missing/unreadable GeoIP data must not prevent the USD fallback.
            }
            $plugins['conversion']['country'] = $ctx->country !== null ? strtoupper($ctx->country) : null;
            $plugins['conversion']['currency'] = VisitorCurrency::forCountry($ctx->country);
            $plugins['conversion']['rotation']=PopupRotation::current($this->settings);
            $plugins['conversion']['baseUrl']=(string)$request->getUri()->withPath('/plugins/')->withQuery('')->withFragment('');
            $plugins['conversion']['eventToken']=RotationEventController::token();
            $plugins['conversion']['templateFormats']=array_column(Rotation::catalog()['templates'],'format','id');
        }
        $response->getBody()->write(json_encode(['plugins' => (object)$plugins], JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('CDN-Cache-Control', 'no-store')->withHeader('Cloudflare-CDN-Cache-Control', 'no-store')
            ->withHeader('Access-Control-Allow-Origin', '*');
    }
}
