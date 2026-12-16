<?php

declare(strict_types=1);
namespace App\Plugin;
use App\Admin\Repository\SettingsRepository;
use App\Shared\Db\Connection;
use App\Shared\RateLimit\RateLimiter;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

final class RotationEventController
{
    public function __construct(private readonly SettingsRepository $settings,private readonly Connection $db, private readonly RateLimiter $limiter) {}
    public static function token(?int $hour=null): string
    {
        $secret=(string)($_ENV['APP_SECRET']??'');if($secret==='')return '';
        $hour??=(int)floor(time()/3600);return $hour.'.'.hash_hmac('sha256','plugin-rotation:'.$hour,$secret);
    }
    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $token=$data['token']??'';if(!is_string($token)||$token===''||(!hash_equals(self::token(),$token)&&!hash_equals(self::token((int)floor(time()/3600)-1),$token)))throw new \InvalidArgumentException('Expired event token');
        if(!$this->settings->getBool('plugin_conversion_enabled',false))throw new \InvalidArgumentException('Plugin disabled');
        $set=null;foreach(PopupRotation::acceptedSets($this->settings) as $s)if($s['enabled']&&$s['id']===($data['setId']??null))$set=$s;
        if(!$set)throw new \InvalidArgumentException('Set unavailable');
        foreach(['eventId','visit','showId'] as $key)if(!is_string($data[$key]??null)||!preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/Di',$data[$key]))throw new \InvalidArgumentException('Invalid event ID');
        $position=$data['position']??0;$close=($data['event']??'')==='close';
        if(!is_int($position)||$position<($close?0:1)||$position>3)throw new \InvalidArgumentException('Invalid position');
        if($set['mode']==='fixed'){
            $template=null;foreach($set['compositions'] as $c)if($c['layout']===($data['layoutId']??null))$template=$c;
            $parts=explode(':',(string)($data['compositionId']??''));$ids=array_slice($parts,1);
            if(!$template||$parts[0]!==$template['layout']||count($ids)!==3||count(array_unique($ids))!==3||array_diff($ids,$set['offers'])||(!$close&&(($ids[$position-1]??null)!==($data['offerId']??null)||($template['artIds'][$position-1]??null)!==($data['artId']??null))))throw new \InvalidArgumentException('Invalid fixed popup');
        }elseif($set['mode']==='compositions'){
            $composition=null;foreach($set['compositions'] as $c)if($c['enabled']&&$c['id']===($data['compositionId']??null))$composition=$c;
            if(!$composition||$composition['layout']!==($data['layoutId']??null)||(!$close&&(($composition['offerIds'][$position-1]??null)!==($data['offerId']??null)||($composition['artIds'][$position-1]??null)!==($data['artId']??null))))throw new \InvalidArgumentException('Invalid composition');
        }else{
            if(!in_array($data['layoutId']??null,$set['layouts'],true)||(!$close&&(!in_array($data['offerId']??null,$set['offers'],true)||!in_array($data['artId']??null,$set['art'],true))))throw new \InvalidArgumentException('Invalid automatic combination');
            if(!is_string($data['compositionId']??null)||strlen($data['compositionId'])>500)throw new \InvalidArgumentException('Invalid combination ID');
        }
        if(!is_string($data['language']??null)||strlen($data['language'])>20)throw new \InvalidArgumentException('Invalid language length');
        foreach(['language'=>'/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D','country'=>'/^(?:[A-Z]{2})?$/D','currency'=>'/^[A-Z]{3}$/D'] as $key=>$pattern)if(!is_string($data[$key]??null)||!preg_match($pattern,$data[$key]))throw new \InvalidArgumentException('Invalid locale');
        return $set;
    }
    /** @param array<string, mixed> $d */
    private function record(array $d): void
    {
        $this->db->execute('INSERT INTO core.plugin_conversion_events(event_id,visit_id,show_id,event,set_id,composition_id,layout_id,offer_id,art_id,position,language,country,currency) VALUES(:event_id,:visit,:show,:event,:set,:composition,:layout,:offer,:art,:position,:language,:country,:currency) ON CONFLICT DO NOTHING',
            ['event_id'=>$d['eventId'],'visit'=>$d['visit'],'show'=>$d['showId'],'event'=>$d['event'],'set'=>$d['setId'],'composition'=>$d['compositionId'],'layout'=>$d['layoutId'],'offer'=>$d['offerId']??'','art'=>$d['artId']??'','position'=>$d['position'],'language'=>$d['language'],'country'=>$d['country'],'currency'=>$d['currency']]);
    }
    public function event(Request $request,Response $response): Response
    {
        try{
            // Use the server-resolved client, never caller-supplied attribution headers.
            $ip=\App\Shared\Http\ClientIp::from($request);
            $decision=$this->limiter->hit('plugin-events:'.hash('sha256',$ip!==''?$ip:'unknown'),120,60);
            if(!$decision->allowed)return $response->withStatus(429)->withHeader('Access-Control-Allow-Origin','*')->withHeader('Cache-Control','no-store')->withHeader('Retry-After',(string)max(1,$decision->resetAt-time()));
            $raw=(string)$request->getBody();if(strlen($raw)>8192)throw new \InvalidArgumentException('Event too large');$data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($data)||!in_array($data['event']??null,['impression','close','click'],true))throw new \InvalidArgumentException('Invalid event');$this->validate($data);$this->record($data);return $response->withStatus(204)->withHeader('Access-Control-Allow-Origin','*')->withHeader('Cache-Control','no-store');}
        catch(\InvalidArgumentException|\JsonException){return $response->withStatus(422)->withHeader('Access-Control-Allow-Origin','*');}
        catch(\Throwable){return $response->withStatus(503)->withHeader('Access-Control-Allow-Origin','*');}
    }
    public function go(Request $request,Response $response): Response
    {
        try{$raw=$request->getQueryParams()['data']??'';if(!is_string($raw)||strlen($raw)>8192)throw new \InvalidArgumentException('Invalid click');$data=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($data)||($data['event']??'')!=='click')throw new \InvalidArgumentException('Invalid click');$set=$this->validate($data);$url=$set['destinations'][$data['offerId']]??null;if(!$url)throw new \InvalidArgumentException('Destination missing');try{$this->record($data);}catch(\Throwable $e){error_log('[plugins] Click event storage unavailable');}return $response->withStatus(302)->withHeader('Location',$url)->withHeader('Cache-Control','no-store')->withHeader('Referrer-Policy','no-referrer');}
        catch(\InvalidArgumentException|\JsonException){return $response->withStatus(410)->withHeader('Cache-Control','no-store');}
    }
}
