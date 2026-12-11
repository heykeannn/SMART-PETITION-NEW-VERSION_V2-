<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/bsit_subject_batch.php';

$rows=bsit_subject_batch_dataset();
$assert=static function(bool $condition,string $message):void { if (!$condition) throw new RuntimeException($message); };
$codes=array_column($rows,'subject_code'); $map=[];
foreach ($rows as $row) $map[$row['subject_code']]=$row;
$edges=[];
foreach ($rows as $row) foreach ($row['prerequisite_codes'] as $prereq) {
    $assert($prereq!==$row['subject_code'],'Self prerequisite in source dataset.');
    $assert(isset($map[$prereq]),'Prerequisite target is missing from the included source dataset: '.$prereq);
    $edges[]=['target'=>$row['subject_code'],'prerequisite'=>$prereq];
}
$assert(count($rows)===47,'Expected all 47 included subject entries.');
$assert(count(array_filter($rows,static fn(array $r):bool=>(bool)$r['prerequisite_codes']))===24,'Expected 24 subjects with listed prerequisites.');
$assert(count($edges)===27,'Expected all 27 prerequisite relationships.');
$assert(count(array_filter($rows,static fn(array $r):bool=>!$r['prerequisite_codes']))===23,'Expected 23 no-listed-prerequisite rows for review.');
$assert(count(BSIT_BATCH_EXCLUDED)===5,'Expected all five explicit exclusions.');
$assert(!array_intersect($codes,array_keys(BSIT_BATCH_EXCLUDED)),'An excluded subject is in the batch.');

$adj=[]; foreach ($edges as $edge) $adj[$edge['target']][]=$edge['prerequisite'];
$state=[];
$visit=function(string $node) use (&$visit,&$state,$adj):bool {
    if (($state[$node]??0)===1) return true;
    if (($state[$node]??0)===2) return false;
    $state[$node]=1;
    foreach ($adj[$node]??[] as $next) if ($visit($next)) return true;
    $state[$node]=2; return false;
};
foreach ($codes as $code) $assert(!$visit($code),'Circular prerequisite chain in source data.');

echo "PASS: 47 included subjects, 24 prerequisite subjects, 27 relationships, 23 no-listed-prerequisite rows, exclusions, and acyclic graph.\n";
