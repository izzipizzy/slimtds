<?php

declare(strict_types=1);
namespace App\Plugin;
use App\Admin\Repository\SettingsRepository;
use App\Shared\Db\Connection;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class RotationController
{
    public function __construct(private readonly SettingsRepository $settings,private readonly Connection $db) {}
    public function __invoke(Request $request,Response $response): Response
    {
        try {
            if($request->getMethod()!=='GET')return $response->withStatus(405)->withHeader('Allow','GET');
            $rotation=FixedPopups::rotation($this->settings->getInt('plugin_conversion_delay',8),$this->settings->getBool('plugin_conversion_behavior_required',true));
            $stats=[];$statsAvailable=true;
            try{$stats=$this->db->fetchAll("SELECT set_id, composition_id, layout_id, offer_id, art_id, position, language, country, currency, count(*) FILTER (WHERE event='impression') AS impressions, count(*) FILTER (WHERE event='click') AS clicks, count(*) FILTER (WHERE event='close') AS closes FROM core.plugin_conversion_events WHERE created_at >= now() - interval '30 days' GROUP BY set_id, composition_id, layout_id, offer_id, art_id, position, language, country, currency ORDER BY clicks DESC, impressions DESC LIMIT 500");}catch(\Throwable){$statsAvailable=false;}
            $payload=['rotation'=>$rotation,'csrf'=>$request->getAttribute('csrf_token'),'globalEnabled'=>$this->settings->getBool('plugin_conversion_enabled',false),'stats'=>$stats,'statsAvailable'=>$statsAvailable];
        }catch(\InvalidArgumentException|\JsonException $e){$response=$response->withStatus(422);$payload=['error'=>$e->getMessage()];}
        $response->getBody()->write(json_encode($payload,JSON_THROW_ON_ERROR));return $response->withHeader('Content-Type','application/json')->withHeader('Cache-Control','no-store');
    }
}
