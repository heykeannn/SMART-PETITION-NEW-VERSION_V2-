<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';

function employee_profile_fields(array $fields,array $allowed): void {
    if(array_diff(array_keys($fields),$allowed)) throw new DomainException('Account identifiers, role, campus authorization and privileges cannot be changed through My Profile.');
}
function employee_profile_actor(): array {
    $actor=current_user();
    if(!$actor || $actor['role']!=='campus_director') throw new DomainException('Only the signed-in Campus Director can manage this profile.');
    return $actor;
}
function update_employee_personal_profile(array $fields): void {
    $actor=employee_profile_actor();
    employee_profile_fields($fields,['csrf','action','first_name','last_name']);
    $names=[];
    foreach(['first_name','last_name'] as $field){
        $value=is_string($fields[$field] ?? null) ? trim($fields[$field]) : '';
        if($value==='' || !preg_match('//u',$value) || mb_strlen($value)>100 || preg_match('/[\x00-\x1F\x7F]/u',$value)) throw new DomainException('Enter valid first and last names, up to 100 characters each.');
        $names[$field]=$value;
    }
    $pdo=db();$pdo->beginTransaction();
    try{
        query('SELECT user_id FROM users WHERE user_id=? FOR UPDATE',[$actor['user_id']]);
        query('UPDATE employees SET first_name=?,last_name=? WHERE user_id=?',[$names['first_name'],$names['last_name'],$actor['user_id']]);
        audit('employee_personal_profile_updated',(int)$actor['user_id'],(int)profile($actor)['employee_id']);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

