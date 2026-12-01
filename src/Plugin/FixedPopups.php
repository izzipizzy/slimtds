<?php

declare(strict_types=1);
namespace App\Plugin;

/** Built-in content: no per-site rotation form or separate outbound destination. */
final class FixedPopups
{
    /** @return array<string, mixed> */
    public static function rotation(int $delay=8, bool $behaviorRequired=true): array
    {
        $library=json_decode((string)file_get_contents(dirname(__DIR__,2).'/resources/offer-studio/library.json'),true,32,JSON_THROW_ON_ERROR);
        $pool=[];$amounts=[];
        foreach($library['offers'] as $offer){
            if(($offer['category']??'')!=='casino')continue;
            if(in_array($offer['valueType']??'', ['spins','percentage'],true))$pool[]=$offer['id'];
            elseif(isset($offer['verifiedAmounts']['USD'])){$pool[]=$offer['id'];$amounts[$offer['id']]=$offer['verifiedAmounts'];}
        }
        $base=['motion'=>true,'backdrop'=>['enabled'=>true,'opacity'=>55,'blur'=>6,'blockClicks'=>true],'offerIds'=>array_slice($pool,0,3),'enabled'=>true];
        $compositions=[];
        foreach([['split','Mint spotlight',['source-1','source-4','source-2']],['choice','Choose your bonus',['source-4','source-2','source-1']],['chest','Midnight chest',['source-2','source-1','source-4']]] as [$layout,$name,$art])$compositions[]=$base+['id'=>'fixed-'.$layout,'name'=>$name,'layout'=>$layout,'artIds'=>$art];
        return ['behaviorRequired'=>$behaviorRequired,'sets'=>[['id'=>'casino-fixed','name'=>'Casino offers','enabled'=>true,'mode'=>'fixed','destinationPolicy'=>'site','count'=>3,'delay'=>max(1,min(300,$delay)),'repeatDelay'=>60,'maxShows'=>3,'formats'=>['popup'],'layouts'=>['split','choice','chest'],'offers'=>$pool,'art'=>['source-1','source-2','source-4'],'compositions'=>$compositions,'amounts'=>$amounts]]];
    }
}
