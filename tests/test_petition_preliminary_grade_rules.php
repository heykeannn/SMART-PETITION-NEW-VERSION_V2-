<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/petition_grade_record.php';
$cases=[
    ['5.0','target','failed_target'],['5.00','target','failed_target'],['2.0','target','blocked_passing'],['INC','target','blocked_incomplete'],
    ['4.0','target','unresolved'],['DRP','target','unresolved'],['1.0','prerequisite','passed'],
    ['3.0','prerequisite','passed'],['3.01','prerequisite','unresolved'],['4.0','prerequisite','unresolved'],
    ['5.0','prerequisite','failed'],['INC','prerequisite','incomplete'],['UNKNOWN','prerequisite','unresolved'],
];
foreach($cases as [$grade,$purpose,$expected]){
    $actual=petition_grade_preliminary_result($grade,$purpose)['state'];
    if($actual!==$expected)throw new RuntimeException("{$purpose} grade {$grade}: expected {$expected}, got {$actual}");
    echo "PASS: {$purpose} grade {$grade} => {$expected}\n";
}
echo count($cases)." preliminary grade checks passed.\n";
