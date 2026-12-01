<?php
require __DIR__.'/../../src/Plugin/Rotation.php';
use App\Plugin\Rotation;
function check(bool $v,string $message): void {if(!$v)throw new RuntimeException($message);}
function rejects(array $data,string $message): void {try{Rotation::validate($data);}catch(InvalidArgumentException){return;}throw new RuntimeException($message);}
$base=['sets'=>[['id'=>'casino','name'=>'Casino','enabled'=>false,'mode'=>'compositions','formats'=>['popup'],'layouts'=>['split'],'offers'=>['offer-2','offer-3'],'art'=>['source-1'],'compositions'=>[['id'=>'variant-a','layout'=>'split','offerIds'=>['offer-2','offer-3'],'artIds'=>['source-1','source-1']]]]]];
check(count(Rotation::validate($base)['sets'][0]['compositions'])===1,'draft compositions validate');
$enabled=$base;$enabled['sets'][0]['enabled']=true;rejects($enabled,'activation requires explicit destinations');
$enabled['sets'][0]['destinations']=['offer-2'=>'https://example.test/a','offer-3'=>'https://example.test/b'];rejects($enabled,'activation requires explicit amounts');
$enabled['sets'][0]['amounts']=['offer-2'=>['USD'=>0,'ARS'=>800000],'offer-3'=>['USD'=>500]];
check(Rotation::validate($enabled)['sets'][0]['amounts']['offer-2']['USD']===0,'zero is a valid explicit amount');
$bad=$enabled;$bad['sets'][0]['destinations']['offer-2']='javascript:alert(1)';rejects($bad,'unsafe redirect rejected');
$bad=$enabled;$bad['sets'][0]['compositions'][0]['offerIds']=['offer-2','offer-2'];rejects($bad,'duplicate offers rejected');
$bad=$enabled;$bad['sets'][0]['formats']=['sticky'];rejects($bad,'layout format mismatch rejected');
$bad=$enabled;$bad['sets'][0]['amounts']['offer-2']['EUR']=-1;rejects($bad,'negative amount rejected');
$bad=$enabled;$bad['sets'][0]['repeatDelay']=0;rejects($bad,'zero repeat delay rejected');
$bad=$enabled;$bad['sets'][0]['compositions'][0]['artIds']=['missing','source-1'];rejects($bad,'unknown artwork rejected');
$bad=$enabled;$bad['sets'][]=$bad['sets'][0];rejects($bad,'duplicate set IDs rejected');
$bad=$enabled;$bad['sets'][0]['mode']='auto';$bad['sets'][0]['count']=3;rejects($bad,'not enough auto offers rejected');
$inactive=$enabled;$inactive['sets'][0]['compositions'][]=['id'=>'inactive','enabled'=>false,'layout'=>'editorial','offerIds'=>['offer-0','offer-1'],'artIds'=>['source-1','source-1']];check(count(Rotation::validate($inactive)['sets'][0]['compositions'])===2,'inactive compositions do not require destinations or allowed formats');
$catalog=Rotation::catalog();$serialized=json_encode($catalog);check(!str_contains($serialized,'https://'),'public catalog has no research URLs');check(!str_contains($serialized,'sourceHost'),'public catalog has no source hosts');
echo "PASS rotation validation: drafts, activation, real USD fallback, safe URLs, distinct offers, formats, bounds and sanitized catalog\n";
