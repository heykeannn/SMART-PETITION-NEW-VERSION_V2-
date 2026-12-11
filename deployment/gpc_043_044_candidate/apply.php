<?php
declare(strict_types=1);

// Explicitly invoked candidate runner. It is not discovered by the normal
// migration runner and defaults to read-only dry-run mode.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__, 2) . '/app/config.php';

const GPC57_ALLOWED_DATABASES = ['evsu_petition_system', 'evsu_paymongo_test_652dc5203f'];
const GPC57_BASE_TABLES = [
    'schema_versions','users','employees','petition_groups','group_assessments',
    'fee_assessments','petitions','students','group_assessment_workflow_events',
];
const GPC57_TABLES = [
    'group_payment_certification_sequences',
    'group_payment_certifications',
    'group_payment_certification_members',
    'group_payment_certification_events',
];

function gpc57_fail(string $message): never
{
    fwrite(STDERR, "GPC candidate stopped: {$message}\n");
    exit(1);
}

function gpc57_options(array $argv): array
{
    $out = ['apply'=>false,'target'=>'','confirm'=>'','approval_ref'=>'','backup_ref'=>''];
    foreach (array_slice($argv,1) as $arg) {
        if ($arg === '--apply') { $out['apply'] = true; continue; }
        if ($arg === '--dry-run') { $out['apply'] = false; continue; }
        if (preg_match('/^--(target|confirm-target|approval-ref|backup-reference)=(.*)$/D',$arg,$m)) {
            $key = ['target'=>'target','confirm-target'=>'confirm','approval-ref'=>'approval_ref','backup-reference'=>'backup_ref'][$m[1]];
            $out[$key] = $m[2]; continue;
        }
        gpc57_fail('Unsupported argument. See the candidate README for the exact invocation.');
    }
    return $out;
}

function gpc57_pdo(string $target): PDO
{
    if (env('DB_DATABASE') !== $target) gpc57_fail('Configured DB_DATABASE does not exactly match --target.');
    $user = env('MIGRATE_DB_USERNAME');
    $pass = env('MIGRATE_DB_PASSWORD');
    if ($user === '' || $pass === '') gpc57_fail('A separately provisioned migration account is required.');
    $host = env('DB_HOST','127.0.0.1');
    $port = env('DB_PORT','3306');
    try {
        $pdo = new PDO("mysql:host={$host};port={$port};dbname={$target};charset=utf8mb4",$user,$pass,[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
    } catch (Throwable $e) { gpc57_fail('Could not connect with the configured migration account.'); }
    if ((string)$pdo->query('SELECT DATABASE()')->fetchColumn() !== $target) gpc57_fail('Live DATABASE() identity does not match --target.');
    if ((string)$pdo->query("SELECT SUBSTRING_INDEX(CURRENT_USER(),'@',1)")->fetchColumn() !== $user) gpc57_fail('Connected database actor does not match MIGRATE_DB_USERNAME.');
    return $pdo;
}

function gpc57_assert_scoped_ddl(PDO $pdo,string $target): void
{
    $grants = $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);
    $targetGrant = false;
    foreach ($grants as $grant) {
        if (preg_match('/\bON\s+\*\.\*/i',(string)$grant)
            && preg_match('/\b(ALL PRIVILEGES|CREATE|ALTER|DROP|INDEX)\b/i',(string)$grant)) {
            gpc57_fail('Migration account has global DDL privileges; use a database-scoped account.');
        }
        if (preg_match('/\bON\s+`?'.preg_quote($target,'/').'`?\.\*/i',(string)$grant)
            && preg_match('/\b(ALL PRIVILEGES|CREATE)\b/i',(string)$grant)
            && preg_match('/\b(ALL PRIVILEGES|ALTER)\b/i',(string)$grant)
            && preg_match('/\b(ALL PRIVILEGES|INDEX)\b/i',(string)$grant)
            && preg_match('/\b(ALL PRIVILEGES|SELECT)\b/i',(string)$grant)
            && preg_match('/\b(ALL PRIVILEGES|INSERT)\b/i',(string)$grant)) $targetGrant = true;
    }
    if (!$targetGrant) gpc57_fail('Migration account lacks the required scoped CREATE/ALTER/INDEX/SELECT/INSERT grant.');
}

function gpc57_table_engine(PDO $pdo,string $table): ?string
{
    $q=$pdo->prepare('SELECT engine FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    $q->execute([$table]);$v=$q->fetchColumn();return $v===false?null:(string)$v;
}

function gpc57_column(PDO $pdo,string $table,string $column): ?array
{
    $q=$pdo->prepare('SELECT column_type,is_nullable,column_default,extra FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');
    $q->execute([$table,$column]);$r=$q->fetch();return $r?:null;
}

function gpc57_require_column(PDO $pdo,string $table,string $column,string $typePrefix): void
{
    $col=gpc57_column($pdo,$table,$column);
    if(!$col||stripos((string)$col['column_type'],$typePrefix)!==0) gpc57_fail("Unexpected or missing column {$table}.{$column}.");
}

function gpc57_index(PDO $pdo,string $table,string $name,bool $unique,array $columns): bool
{
    $q=$pdo->prepare('SELECT non_unique,column_name FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=? ORDER BY seq_in_index');
    $q->execute([$table,$name]);$rows=$q->fetchAll();
    if(!$rows)return false;
    $actual=array_column($rows,'column_name');
    if(((int)$rows[0]['non_unique']===0)!==$unique||$actual!==$columns)gpc57_fail("Index definition mismatch for {$table}.{$name}.");
    return true;
}

function gpc57_validate_base(PDO $pdo): void
{
    foreach(GPC57_BASE_TABLES as $table)if(gpc57_table_engine($pdo,$table)!=='InnoDB')gpc57_fail("Required base table {$table} is missing or is not InnoDB.");
    $q=$pdo->query('SELECT 1 FROM schema_versions WHERE version=35');
    if(!$q->fetchColumn())gpc57_fail('Cashier workflow schema marker 035 is required.');
    foreach([
        ['users','user_id','int'],['employees','employee_id','int'],['petition_groups','group_id','int'],
        ['group_assessments','group_assessment_id','int'],['group_assessments','group_id','int'],
        ['fee_assessments','assessment_id','int'],['petitions','petition_id','int'],['students','student_id','int'],
    ] as [$table,$column,$type])gpc57_require_column($pdo,$table,$column,$type);
    $role=(string)$pdo->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='role'")->fetchColumn();
    if(!str_contains($role,"'cashier'"))gpc57_fail('Cashier role is absent from users.role; migration 035 baseline is incomplete.');
}

function gpc57_validate(PDO $pdo,bool $documents): void
{
    foreach(GPC57_TABLES as $table)if(gpc57_table_engine($pdo,$table)!=='InnoDB')gpc57_fail("GPC table {$table} is missing or is not InnoDB.");
    $required=[
        'group_payment_certification_sequences'=>['sequence_year'=>'smallint','next_number'=>'int'],
        'group_payment_certifications'=>['certification_id'=>'bigint','certification_reference'=>'varchar','group_id'=>'int','group_assessment_id'=>'int','snapshot_sha256'=>'char','eligible_count'=>'int','total_assessment_cents'=>'bigint','verified_payments_cents'=>'bigint','certified_by_employee_id'=>'int','certified_at'=>'datetime','validity_status'=>'enum','active_assessment_id'=>'int'],
        'group_payment_certification_members'=>['certification_id'=>'bigint','assessment_id'=>'int','petition_id'=>'int','student_id'=>'int','obligation_cents'=>'bigint','verified_paid_cents'=>'bigint','payment_evidence_json'=>'longtext'],
        'group_payment_certification_events'=>['event_id'=>'bigint','certification_id'=>'bigint','event_type'=>'enum','actor_user_id'=>'int','event_key'=>'varchar','details_json'=>'longtext','created_at'=>'datetime'],
    ];
    foreach($required as $table=>$columns)foreach($columns as $column=>$prefix)gpc57_require_column($pdo,$table,$column,$prefix);
    foreach([
        ['group_payment_certifications','uq_gpc_reference',true,['certification_reference']],
        ['group_payment_certifications','uq_gpc_active_assessment',true,['active_assessment_id']],
        ['group_payment_certification_members','PRIMARY',true,['certification_id','assessment_id']],
        ['group_payment_certification_events','uq_gpc_event_key',true,['event_key']],
    ] as [$table,$name,$unique,$columns])if(!gpc57_index($pdo,$table,$name,$unique,$columns))gpc57_fail("Required index {$table}.{$name} is missing.");
    foreach(['fk_gpc_group','fk_gpc_assessment','fk_gpc_cashier','fk_gpc_member_certification','fk_gpc_member_assessment','fk_gpc_member_petition','fk_gpc_member_student','fk_gpc_event_certification','fk_gpc_event_actor'] as $fk){
        $q=$pdo->prepare('SELECT 1 FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND constraint_name=?');$q->execute([$fk]);if(!$q->fetchColumn())gpc57_fail("Required foreign key {$fk} is missing.");
    }
    if($documents){
        gpc57_require_column($pdo,'group_payment_certifications','document_storage_key','varchar');
        gpc57_require_column($pdo,'group_payment_certifications','document_sha256','char');
        if(!gpc57_index($pdo,'group_payment_certifications','uq_gpc_document_storage_key',true,['document_storage_key']))gpc57_fail('GPC document-key unique index is missing.');
    }
}

function gpc57_marker(PDO $pdo,int $version): bool
{
    $q=$pdo->prepare('SELECT 1 FROM schema_versions WHERE version=?');$q->execute([$version]);return (bool)$q->fetchColumn();
}

function gpc57_run_file(PDO $pdo,string $path): void
{
    $sql=file_get_contents($path);if($sql===false)gpc57_fail('Candidate SQL file is unavailable.');
    $sql=preg_replace('/^\s*--.*$/m','',$sql);
    foreach(explode(';',$sql) as $statement){$statement=trim($statement);if($statement!=='')$pdo->exec($statement);}
}

$options=gpc57_options($argv);
$target=$options['target'];
if(!in_array($target,GPC57_ALLOWED_DATABASES,true)||$options['confirm']!==$target)gpc57_fail('Provide --target and an identical --confirm-target from the two-name allowlist.');
if($target==='evsu_petition_system'&&$options['apply']){
    if(env('GPC_PRODUCTION_DBA_AUTHORIZED','0')!=='1'||$options['approval_ref']===''||$options['backup_ref']==='')gpc57_fail('Institutional apply requires GPC_PRODUCTION_DBA_AUTHORIZED=1, an approval reference, and a verified backup reference.');
}
$pdo=gpc57_pdo($target);gpc57_assert_scoped_ddl($pdo,$target);gpc57_validate_base($pdo);
$version=(string)$pdo->query('SELECT VERSION()')->fetchColumn();if(!str_contains($version,'MariaDB')||version_compare((preg_replace('/[^0-9.].*$/','',$version)?:'0'),'10.6','<'))gpc57_fail('Candidate requires MariaDB 10.6 or newer.');
$lock='evsu_gpc_043_044_candidate';if((int)$pdo->query('SELECT GET_LOCK('.$pdo->quote($lock).',0)')->fetchColumn()!==1)gpc57_fail('Another GPC migration session holds the lock.');
try{
    if(!$options['apply']){
        $exists=[];foreach(GPC57_TABLES as $table)$exists[$table]=gpc57_table_engine($pdo,$table)!==null;
        $docKeys=['document_storage_key'=>gpc57_column($pdo,'group_payment_certifications','document_storage_key')!==null,'document_sha256'=>gpc57_column($pdo,'group_payment_certifications','document_sha256')!==null];
        echo json_encode(['mode'=>'dry-run','database'=>$target,'mariadb'=>$version,'marker_035'=>true,'marker_043'=>gpc57_marker($pdo,43),'marker_044'=>gpc57_marker($pdo,44),'gpc_tables_present'=>$exists,'document_columns_present'=>$docKeys,'ddl_executed'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";exit(0);
    }
    gpc57_run_file($pdo,__DIR__.'/043_group_payment_certification.sql');gpc57_validate($pdo,false);
    $pdo->exec('INSERT IGNORE INTO schema_versions(version) VALUES(43)');
    gpc57_run_file($pdo,__DIR__.'/044_gpc_immutable_documents.sql');gpc57_validate($pdo,true);
    $pdo->exec('INSERT IGNORE INTO schema_versions(version) VALUES(44)');
    if(!gpc57_marker($pdo,43)||!gpc57_marker($pdo,44))gpc57_fail('Final schema markers did not verify.');
    echo json_encode(['mode'=>'apply','database'=>$target,'result'=>'schema validated','markers'=>[35,43,44],'ddl_repeat_safe'=>true,'financial_records_touched'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),"\n";
} finally {$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
