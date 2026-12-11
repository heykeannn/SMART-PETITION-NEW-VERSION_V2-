<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/subject_identity.php';

if (!in_array('--apply', $argv, true)) {
    fwrite(STDERR, "Usage: php tools/reconcile_subject_identity_duplicates.php --apply\n");
    exit(2);
}
$pdo = db();
$database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
if ($database === '') throw new RuntimeException('No database selected.');
$tableExists = static fn(string $name): bool => (bool)query('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$name])->fetchColumn();
$version = (int)query('SELECT COALESCE(MAX(version),0) FROM schema_versions')->fetchColumn();
if ($version < 39) throw new RuntimeException('Migration 039 must be recorded before subject reconciliation.');
$migration = dirname(__DIR__) . '/assets/database/migrations/040_subject_identity_deduplication.sql';
$sql = (string)file_get_contents($migration);
$registryExists=$tableExists('subject_identity_registry');
$aliasesExist=$tableExists('subject_master_aliases');
if ($registryExists !== $aliasesExist) throw new RuntimeException('Migration 040 is only partially installed; use the pre-migration backup before retrying.');
if (!$registryExists) {
    foreach (array_filter(array_map('trim', explode(';', preg_replace('/^--.*$/m', '', $sql)))) as $statement) {
        if (preg_match('/INSERT\s+IGNORE\s+INTO\s+schema_versions/i', $statement)) continue;
        $pdo->exec($statement);
    }
}

$pairs = [
    40 => 64, // GEN. ED. 003 / GEN ED 003
    23 => 76, // GEN. ED. 005 / GEN ED 005
    45 => 61, // GEN. ED. 006 / GEN ED 006
    41 => 71, // GEN. ED. 007 / GEN ED 007
    37 => 67, // IT213 / IT 213
    36 => 68, // IT233 / IT 233
    30 => 69, // IT253 / IT 253
];
$programId = 1; // BSIT, verified from subject_programs and curriculum mappings.
$pdo->beginTransaction();
try {
    foreach ($pairs as $aliasId => $canonicalId) {
        $ids = [$aliasId,$canonicalId];
        $rows = query('SELECT subject_id,subject_code,subject_name,units,department_id,is_active FROM subjects WHERE subject_id IN (?,?) ORDER BY subject_id FOR UPDATE',$ids)->fetchAll();
        if (count($rows) !== 2) throw new RuntimeException("Expected both master subjects $aliasId and $canonicalId.");
        [$alias,$canonical] = $rows;
        if (subject_identity_normalize_code((string)$alias['subject_code']) !== subject_identity_normalize_code((string)$canonical['subject_code'])
            || subject_identity_normalize_title((string)$alias['subject_name']) !== subject_identity_normalize_title((string)$canonical['subject_name'])
            || (float)$alias['units'] !== (float)$canonical['units']
            || (int)$alias['department_id'] !== (int)$canonical['department_id']) {
            throw new RuntimeException("Verified identity fields changed for pair $aliasId/$canonicalId; no merge was applied.");
        }
        if (!(bool)query('SELECT 1 FROM subject_programs WHERE subject_id=? AND program_id=?',[$aliasId,$programId])->fetchColumn()
            || !(bool)query('SELECT 1 FROM subject_programs WHERE subject_id=? AND program_id=?',[$canonicalId,$programId])->fetchColumn()) {
            throw new RuntimeException("Pair $aliasId/$canonicalId no longer has the verified BSIT scope.");
        }
        if ((int)query('SELECT COUNT(*) FROM curriculum_subjects WHERE subject_id=?',[$aliasId])->fetchColumn() !== 0
            || (int)query('SELECT COUNT(*) FROM curriculum_subjects WHERE subject_id=?',[$canonicalId])->fetchColumn() < 1) {
            throw new RuntimeException("Curriculum placement changed for pair $aliasId/$canonicalId; refusing to infer canonical placement.");
        }
        $refs = query("SELECT table_name,column_name FROM information_schema.key_column_usage WHERE constraint_schema=DATABASE() AND referenced_table_name='subjects' AND referenced_column_name='subject_id'")->fetchAll();
        foreach ($refs as $ref) {
            $table=(string)$ref['table_name']; $column=(string)$ref['column_name'];
            $count=(int)query("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}`=?",[$aliasId])->fetchColumn();
            if ($count && !in_array($table,['subject_programs','program_subject_identities','subject_offerings'],true)) {
                throw new RuntimeException("Unreviewed dependent {$table}.{$column} references alias $aliasId; no merge was applied.");
            }
        }
        $sourceReference = (string)$alias['subject_code'] . ' → ' . (string)$canonical['subject_code'] . '; exact BSIT title and units match; canonical record is mapped to the reviewed curriculum.';
        query('INSERT INTO subject_master_aliases(alias_subject_id,canonical_subject_id,program_id,normalized_code,normalized_title,academic_units,reason) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE canonical_subject_id=VALUES(canonical_subject_id),program_id=VALUES(program_id),normalized_code=VALUES(normalized_code),normalized_title=VALUES(normalized_title),academic_units=VALUES(academic_units),reason=VALUES(reason)',
            [$aliasId,$canonicalId,$programId,subject_identity_normalize_code((string)$canonical['subject_code']),subject_identity_normalize_title((string)$canonical['subject_name']),$canonical['units'],$sourceReference]);
        query('UPDATE program_subject_identities SET subject_id=? WHERE program_id=? AND subject_id=?',[$canonicalId,$programId,$aliasId]);
        query('DELETE FROM subject_programs WHERE subject_id=? AND program_id=?',[$aliasId,$programId]);
        query('UPDATE subjects SET is_active=0 WHERE subject_id=?',[$aliasId]);
    }

    // Seed one unique key for every existing exact program identity. A key
    // collision mapping to different master IDs is an ambiguity and aborts.
    $identities=query('SELECT program_id,subject_id,subject_code,subject_title,academic_units FROM program_subject_identities ORDER BY program_id,program_subject_identity_id FOR UPDATE')->fetchAll();
    $master=query('SELECT sp.program_id,s.subject_id,s.subject_code,s.subject_name,s.units FROM subject_programs sp JOIN subjects s ON s.subject_id=sp.subject_id ORDER BY sp.program_id,s.subject_id FOR UPDATE')->fetchAll();
    foreach(array_merge($master,array_map(static fn(array $r):array=>['program_id'=>$r['program_id'],'subject_id'=>$r['subject_id'],'subject_code'=>$r['subject_code'],'subject_name'=>$r['subject_title'],'units'=>$r['academic_units']],$identities)) as $r){
        subject_identity_reserve((int)$r['program_id'],(string)$r['subject_code'],(string)$r['subject_name'],(float)$r['units'],(int)$r['subject_id']);
    }
    query('INSERT IGNORE INTO schema_versions(version) VALUES (40)');
    if ((int)query('SELECT COUNT(*) FROM subject_master_aliases')->fetchColumn() < count($pairs)) throw new RuntimeException('Alias ledger verification failed.');
    if ((int)query('SELECT COUNT(*) FROM subject_identity_registry')->fetchColumn() < 1) throw new RuntimeException('Subject identity registry was not populated.');
    $pdo->commit();
    echo "PASS: schema 040 subject identity registry populated; seven verified BSIT duplicate masters archived as aliases.\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}
