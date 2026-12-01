<?php
require __DIR__.'/../../src/Plugin/FixedPopups.php';
$rotation=App\Plugin\FixedPopups::rotation();$set=$rotation['sets'][0];
if(count($set['compositions'])!==3||$set['layouts']!==['split','choice','chest']||$set['destinationPolicy']!=='site')throw new RuntimeException('Expected three built-in site-linked popups');
$library=json_decode(file_get_contents(__DIR__.'/../../resources/offer-studio/library.json'),true);$offers=array_column($library['offers'],null,'id');
foreach($set['offers'] as $id){if($offers[$id]['category']!=='casino')throw new RuntimeException('Casino only');foreach(($set['amounts'][$id]??[]) as $currency=>$amount)if(($offers[$id]['verifiedAmounts'][$currency]??null)!==$amount)throw new RuntimeException('No localization demo amounts in fixed runtime');}
if(isset($set['destinations']))throw new RuntimeException('No independent outbound links');
echo "PASS three fixed casino popups, no separate destinations, source-backed amounts only\n";
