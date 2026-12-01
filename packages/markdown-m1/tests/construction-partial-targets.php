<?php
declare(strict_types=1);
namespace OzekiResilience\M1;
define('ABSPATH',__DIR__);
final class ConstructionReadiness {public static function inspect(array $kit): array{return ['blocking'=>$kit['blocking']];}}
final class ConstructionSafety {public static function inspect(array $plan): array{return [];}}
require __DIR__.'/../src/ConstructionPartial.php';
$plan=['held'=>['operation:3'=>'Unclassified block'],'result_targets'=>['recorded:3'=>[],'table:9'=>[],'form:10'=>[],'publish:111'=>[]],'tables'=>['held'=>['page:111'=>'Membership or parent mapping needs the combined registration stage','table:9'=>'Missing table material']],'forms'=>['held'=>['page:112'=>'Membership or parent mapping requires the combined registration stage','form:10'=>'Missing form material']]];
$plan['tail']=[];
$got=ConstructionPartial::annotate($plan,['blocking'=>[]]);
if(array_keys($got['deferred'])!==['recorded:3','table:9','form:10'])throw new \RuntimeException('Only real registration target holds belong in the result');
if($got['result_targets']!==$plan['result_targets'])throw new \RuntimeException('Do not invent an unfinished page from a nonexecuted adapter projection');
echo "PASS partial target ownership and combined registration advisory\n";
