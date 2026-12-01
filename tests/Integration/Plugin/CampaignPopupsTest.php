<?php

declare(strict_types=1);

use App\Admin\Repository\CampaignRepository;
use App\Admin\Repository\SettingsRepository;
use App\Engine\GeoLookup;
use App\Plugin\ConfigController;
use App\Shared\CampaignIdGenerator;
use App\Shared\Db\Connection;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

beforeEach(function (): void {
    $this->db=new Connection(pdo());
    $this->campaigns=new CampaignRepository($this->db,new CampaignIdGenerator());
    $this->settings=new SettingsRepository($this->db);
    $this->previousEnabled=$this->settings->get('plugin_conversion_enabled','0');
    $this->settings->set('plugin_conversion_enabled','1');
    $this->controller=new ConfigController($this->settings,new GeoLookup('/nonexistent-geoip'),$this->campaigns);
    $this->campaignIds=[];
    $this->createCampaign=function (bool $enabled=false,bool $active=true) {
        $campaign=$this->campaigns->create(['name'=>'Popup scope test','slug'=>'scope'.bin2hex(random_bytes(5)),'is_active'=>$active,'conversion_popups'=>$enabled]);
        $this->campaignIds[]=$campaign->id;
        return $campaign;
    };
    $this->configuration=function (array $params): array {
        $request=(new ServerRequestFactory())->createServerRequest('GET','https://tds.test/plugins/config')->withQueryParams($params);
        $response=($this->controller)($request,new Response());
        expect($response->getHeaderLine('Cache-Control'))->toBe('private, no-store');
        expect($response->getHeaderLine('Cloudflare-CDN-Cache-Control'))->toBe('no-store');
        return json_decode((string)$response->getBody(),true,512,JSON_THROW_ON_ERROR)['plugins'];
    };
});

afterEach(function (): void {
    foreach($this->campaignIds as $id)$this->campaigns->delete($id);
    $this->settings->set('plugin_conversion_enabled',$this->previousEnabled);
});

test('campaign popups default off and only opted-in campaign receives global configuration',function (): void {
    $off=($this->createCampaign)();$on=($this->createCampaign)(true);
    expect($off->conversionPopups)->toBeFalse();
    expect(($this->configuration)(['c'=>$off->slug]))->toBe([]);
    $config=($this->configuration)(['c'=>$on->slug]);
    expect($config)->toHaveKey('conversion.rotation');
    expect($config['conversion']['rotation']['sets'][0]['delay'])->toBe($this->settings->getInt('plugin_conversion_delay',8));
    expect($config['conversion']['rotation']['behaviorRequired'])->toBe($this->settings->getBool('plugin_conversion_behavior_required',true));
    $this->settings->set('plugin_conversion_enabled','0');
    expect(($this->configuration)(['c'=>$on->slug]))->toBe([]);
});

test('missing unknown malformed and inactive campaigns never receive popups',function (): void {
    $inactive=($this->createCampaign)(true,false);
    foreach([[],['c'=>'missing-campaign'],['c'=>'../bad'],['c'=>['injected']],['c'=>$inactive->slug]] as $params){
        expect(($this->configuration)($params))->toBe([]);
    }
});

test('campaign checkbox persists and unrelated updates preserve the opt-in',function (): void {
    $campaign=($this->createCampaign)();
    $data=['slug'=>$campaign->slug,'name'=>$campaign->name,'is_active'=>'1'];
    expect($this->campaigns->update($campaign->id,$data+['conversion_popups'=>'1'])->conversionPopups)->toBeTrue();
    expect($this->campaigns->update($campaign->id,$data)->conversionPopups)->toBeTrue();
    expect(($this->configuration)(['c'=>$campaign->slug]))->toHaveKey('conversion');
    expect($this->campaigns->update($campaign->id,$data+['conversion_popups'=>'0'])->conversionPopups)->toBeFalse();
    expect(($this->configuration)(['c'=>$campaign->slug]))->toBe([]);
});
