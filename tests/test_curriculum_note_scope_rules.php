<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/curriculum_management.php';

function note_scope_assert(bool $expected, bool $actual, string $label): void {
    if ($expected !== $actual) throw new RuntimeException($label . ': expected ' . ($expected ? 'blocking' : 'non-blocking'));
}

note_scope_assert(false,curriculum_academic_note_scope_blocks_subject('UNREVIEWED',false,false,false),'unreviewed applicability does not block unrelated subjects');
note_scope_assert(true,curriculum_academic_note_scope_blocks_subject('GLOBAL',false,true,false),'global requirement blocks every subject');
note_scope_assert(true,curriculum_academic_note_scope_blocks_subject('SUBJECTS',true,false,false),'mapped subject remains blocked pending review');
note_scope_assert(false,curriculum_academic_note_scope_blocks_subject('SUBJECTS',false,false,false),'unmapped subject is not blocked by a subject-scoped note');
note_scope_assert(false,curriculum_academic_note_scope_blocks_subject('RESOLVED',true,true,true),'resolved mapped subject uses its separate verified requirement');
note_scope_assert(true,curriculum_academic_note_scope_blocks_subject('RESOLVED',true,false,true),'unreviewed note text remains blocked');
note_scope_assert(true,curriculum_academic_note_scope_blocks_subject('RESOLVED',true,true,false),'missing verified subject rule remains blocked');
note_scope_assert(false,curriculum_academic_note_scope_blocks_subject('RESOLVED',false,true,false),'resolved note does not affect an unmapped subject');
note_scope_assert(false,curriculum_academic_note_scope_blocks_subject('INFORMATIONAL',false,true,false),'reviewed informational note does not affect eligibility');
note_scope_assert(false,curriculum_academic_note_scope_blocks_subject('INFORMATIONAL',false,false,false),'informational notes do not block petition eligibility');
note_scope_assert(true,curriculum_academic_note_scope_blocks_subject('INVALID',false,true,false),'unknown scope fails closed');

echo "PASS: 11 curriculum academic-note applicability scope rules.\n";
