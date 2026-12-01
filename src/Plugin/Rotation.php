<?php

declare(strict_types=1);
namespace App\Plugin;

/** Global library rotation, independent of pixels and campaigns. */
final class Rotation
{
    /** @return array<string, mixed> */
    public static function catalog(): array
    {
        $root = dirname(__DIR__, 2) . '/resources/offer-studio/';
        $library = json_decode((string)file_get_contents($root . 'library.json'), true, 32, JSON_THROW_ON_ERROR);
        // Public catalog contains display material only.
        foreach ($library['offers'] as &$offer) {
            $offer = array_intersect_key($offer, array_flip(['id','category','scope','scopeKey','match','freeSpins','instantRound','valueType','numericValue','amount','extra','currency','previewAmounts','verifiedAmounts','terms']));
        }
        unset($offer);
        foreach ($library['art'] as &$art) $art = array_intersect_key($art, array_flip(['file','name','kind']));
        unset($art);
        return ['offers'=>$library['offers'], 'art'=>$library['art'], 'countryCurrencies'=>$library['countryCurrencies'],
            'templates'=>array_map(fn($t)=>array_intersect_key($t,array_flip(['id','name','format','offerIds','artIds'])), json_decode((string)file_get_contents($root.'templates.json'),true,32,JSON_THROW_ON_ERROR)),
            'locales'=>json_decode((string)file_get_contents($root.'locales.json'),true,32,JSON_THROW_ON_ERROR)];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function validate(array $input): array
    {
        $catalog = self::catalog(); $templates = array_column($catalog['templates'], null, 'id');
        $offers = array_column(array_filter($catalog['offers'],fn($o)=>$o['category']==='casino'),null,'id');
        $art = array_map(fn($a)=>pathinfo($a['file'],PATHINFO_FILENAME),$catalog['art']);
        $integer = static function($n,int $min,int $max): int { $v=filter_var($n,FILTER_VALIDATE_INT); if($v===false||$v<$min||$v>$max)throw new \InvalidArgumentException("Expected integer {$min}–{$max}");return $v; };
        $ids = static function($values,array $allowed,int $min=1,int $max=100): array {if(!is_array($values)||!array_is_list($values)||count($values)<$min||count($values)>$max||count(array_filter($values,'is_string'))!==count($values)||array_diff($values,$allowed)||count(array_unique($values))!==count($values))throw new \InvalidArgumentException('Select valid, distinct library items');return $values;};
        $result=['sets'=>[]]; $sets=$input['sets']??[];
        if(!is_array($sets)||!array_is_list($sets)||count($sets)>20)throw new \InvalidArgumentException('Maximum 20 rotation sets');
        $seen=[];
        foreach($sets as $set){
            if(!is_array($set))throw new \InvalidArgumentException('Invalid rotation set');
            $id=$set['id']??'';if(!is_string($id)||!preg_match('/^[a-zA-Z0-9_-]{1,60}$/D',$id)||isset($seen[$id]))throw new \InvalidArgumentException('Invalid or duplicate set ID');$seen[$id]=true;
            $name=$set['name']??'';if(!is_string($name)||trim($name)===''||strlen($name)>160)throw new \InvalidArgumentException('Set name is required');
            $mode=$set['mode']??'compositions';if(!in_array($mode,['compositions','auto'],true))throw new \InvalidArgumentException('Invalid rotation mode');
            if(!is_bool($set['enabled']??false))throw new \InvalidArgumentException('Enabled must be boolean');
            $clean=['id'=>$id,'name'=>trim($name),'enabled'=>$set['enabled']??false,'mode'=>$mode,'delay'=>$integer($set['delay']??8,1,300),'repeatDelay'=>$integer($set['repeatDelay']??60,10,3600),'maxShows'=>$integer($set['maxShows']??3,1,20),'count'=>$integer($set['count']??3,2,3),
                'formats'=>$ids($set['formats']??['popup'],['popup','sticky','card','inline']), 'layouts'=>$ids($set['layouts']??['split'],array_keys($templates),$mode==='auto'?1:0),
                'offers'=>$ids($set['offers']??array_slice(array_keys($offers),0,3),array_keys($offers),$mode==='auto'?2:0,30),'art'=>$ids($set['art']??array_slice($art,0,3),$art,$mode==='auto'?1:0), 'compositions'=>[],'destinations'=>[],'amounts'=>[],'lockedArt'=>[]];
            $compositions=$set['compositions']??[];if(!is_array($compositions)||!array_is_list($compositions)||count($compositions)>100)throw new \InvalidArgumentException('Maximum 100 compositions');
            $compositionIds=[];
            foreach($compositions as $c){
                $cid=$c['id']??'';if(!is_string($cid)||!preg_match('/^[a-zA-Z0-9_-]{1,60}$/D',$cid)||isset($compositionIds[$cid]))throw new \InvalidArgumentException('Invalid composition ID');$compositionIds[$cid]=true;
                if(!isset($templates[$c['layout']??'']))throw new \InvalidArgumentException('Invalid layout');
                $offerIds=$ids($c['offerIds']??[],array_keys($offers),2,3);$artIds=$c['artIds']??[];
                if(!is_array($artIds)||!array_is_list($artIds)||count($artIds)!==count($offerIds)||count(array_filter($artIds,'is_string'))!==count($artIds)||array_diff($artIds,$art))throw new \InvalidArgumentException('Assign artwork to each offer');
                $backdrop=$c['backdrop']??[];
                foreach(['enabled','blockClicks'] as $flag)if(isset($backdrop[$flag])&&!is_bool($backdrop[$flag]))throw new \InvalidArgumentException('Backdrop flags must be boolean');
                if(isset($c['enabled'])&&!is_bool($c['enabled']))throw new \InvalidArgumentException('Composition enabled must be boolean');
                $clean['compositions'][]=['enabled'=>$c['enabled']??true,'id'=>$cid,'name'=>substr((string)($c['name']??$templates[$c['layout']]['name']),0,160),'layout'=>$c['layout'],'offerIds'=>$offerIds,'artIds'=>$artIds,'motion'=>($c['motion']??true)!==false,
                    'backdrop'=>['enabled'=>($backdrop['enabled']??true),'blockClicks'=>($backdrop['blockClicks']??true),'opacity'=>$integer($backdrop['opacity']??55,0,95),'blur'=>$integer($backdrop['blur']??6,0,24)]];
            }
            if(!is_array($set['destinations']??[])||!is_array($set['amounts']??[]))throw new \InvalidArgumentException('Destinations and amounts must be objects');
            foreach(($set['destinations']??[]) as $oid=>$url){if(!isset($offers[$oid])||!is_string($url)||strlen($url)>2000||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true))throw new \InvalidArgumentException('Destinations must be absolute HTTP(S) URLs');$clean['destinations'][$oid]=$url;}
            foreach(($set['amounts']??[]) as $oid=>$values){if(!isset($offers[$oid])||!is_array($values)||count($values)>200)throw new \InvalidArgumentException('Invalid offer amounts');foreach($values as $currency=>$amount){if(!is_string($currency)||!preg_match('/^[A-Z]{3}$/D',$currency)||(!is_int($amount)&&!is_float($amount))||!is_finite((float)$amount)||$amount<0||$amount>1e12)throw new \InvalidArgumentException('Invalid currency amount');$clean['amounts'][$oid][$currency]=$amount;}}
            if(!is_array($set['lockedArt']??[]))throw new \InvalidArgumentException('Invalid artwork bindings');
            foreach(($set['lockedArt']??[]) as $oid=>$aid){if(!isset($offers[$oid])||!is_string($aid)||!in_array($aid,$clean['art'],true))throw new \InvalidArgumentException('A bound image must be in the allowed artwork pool');$clean['lockedArt'][$oid]=$aid;}
            $activeCompositions=array_values(array_filter($clean['compositions'],fn($c)=>$c['enabled']));
            $active=$mode==='compositions'?array_unique(array_merge([], ...array_column($activeCompositions,'offerIds'))):$clean['offers'];
            if($clean['enabled']){
                if($mode==='compositions'&&!$activeCompositions)throw new \InvalidArgumentException('Save at least one composition before enabling');
                $activeLayouts=$mode==='compositions'?array_column($activeCompositions,'layout'):$clean['layouts'];
                foreach($activeLayouts as $layout)if(!in_array(self::format($templates[$layout]['format']),$clean['formats'],true))throw new \InvalidArgumentException('Every selected layout must match the allowed formats');
                if($mode==='auto'&&count($clean['offers'])<$clean['count'])throw new \InvalidArgumentException('Not enough offers for the selected card count');
                foreach($active as $oid){if(!isset($clean['destinations'][$oid]))throw new \InvalidArgumentException("{$oid}: enter your destination URL");if(!in_array($offers[$oid]['valueType']??'money',['spins','percentage'],true)&&!isset($clean['amounts'][$oid]['USD']))throw new \InvalidArgumentException("{$oid}: enter the real USD fallback amount");}
            }
            $result['sets'][]=$clean;
        }
        return $result;
    }
    public static function format(string $format): string {return match($format){'Sticky bar'=>'sticky','Floating card'=>'card','Inline','Inline selector','Banner','Poster'=>'inline',default=>'popup'};}
}
