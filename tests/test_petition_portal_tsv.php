<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/petition_grade_record.php';

function portal_tsv_word(int $page,int $block,int $line,int $x,int $y,string $word,int $confidence=94): string {
    return implode("\t",[5,$page,$block,1,$line,1,$x,$y,max(12,strlen($word)*9),18,$confidence,$word]);
}
function portal_fixture(array $rows, bool $withTerm=true, string $name='Jane Doe', string $program='OC BSIT'): string {
    $out=["level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext"];
    $out[]=portal_tsv_word(1,1,1,15,10,'EVSU');
    $out[]=portal_tsv_word(1,1,2,15,34,$name);
    $out[]=portal_tsv_word(1,1,3,15,58,$program);
    $headerLine=4;
    if ($withTerm) {
        $out[]=portal_tsv_word(1,1,$headerLine++,15,82,'First');
        $out[]=portal_tsv_word(1,1,$headerLine-1,60,82,'Semester');
        $out[]=portal_tsv_word(1,1,$headerLine++,15,106,'2024-2025');
    }
    $y=130;
    foreach ($rows as $row) {
        if (!empty($row['term'])) {
            $termLine=$headerLine++;
            $x=15;
            foreach (preg_split('/\s+/',$row['term']) as $part) { $out[]=portal_tsv_word(1,1,$termLine,$x,$y,$part); $x+=max(55,strlen($part)*10); }
            $y+=24;
        }
        $ln=$headerLine++;
        foreach ([['Grade',100],['Comp.',200],['Code',300],['Sec.',400],['Description',600]] as [$word,$x]) $out[]=portal_tsv_word(1,2,$ln,$x,$y,$word);
        $y+=24; $ln=$headerLine++;
        $out[]=portal_tsv_word(1,3,$ln,100,$y,$row['grade']);
        if (isset($row['extra_grade'])) $out[]=portal_tsv_word(1,3,$ln,115,$y,$row['extra_grade'],60);
        if (isset($row['completion_grade'])) $out[]=portal_tsv_word(1,3,$ln,200,$y,$row['completion_grade']);
        foreach (preg_split('/\s+/',$row['code']) as $i=>$part) $out[]=portal_tsv_word(1,3,$ln,300+$i*34,$y,$part);
        if (!empty($row['section'])) $out[]=portal_tsv_word(1,3,$ln,400,$y,$row['section']);
        $titleWords=preg_split('/\s+/',$row['title']);
        $wrapAt=(int)($row['wrap_at'] ?? 0);
        foreach ($titleWords as $i=>$part) {
            $targetLine=$wrapAt>0 && $i >= $wrapAt ? $ln+1 : $ln;
            $x=$wrapAt>0 && $i >= $wrapAt ? 540+($i-$wrapAt)*64 : 540+($wrapAt>0 && $i<$wrapAt ? $i : $i)*64;
            $out[]=portal_tsv_word(1,3,$targetLine,$x,$y+($targetLine===$ln+1 ? 18 : 0),$part);
        }
        $y+=28;
    }
    return implode("\n",$out)."\n";
}
function portal_expect(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function portal_reject(string $tsv,array $subject,array $student,string $message): void {
    try { petition_record_match_tsv($tsv,$subject,$student); } catch (DomainException) { return; }
    throw new RuntimeException($message);
}
$subject=['subject_code'=>'IT 353','subject_name'=>'Data Mining and Analytics'];
$student=['first_name'=>'Jane','middle_name'=>'','last_name'=>'Doe','program_code'=>'BSIT'];
$valid=portal_fixture([['grade'=>'5.0','code'=>'IT 353','section'=>'3C','title'=>'Data Mining and Analytics']]);
$result=petition_record_match_tsv($valid,$subject,$student);
portal_expect($result['grade']==='5.0' && $result['section']==='3C','grade-before-code table row not reconstructed');
portal_expect($result['identity_state']==='matched' && $result['program']==='BSIT','full identity/program consistency not detected');
portal_expect($result['profile_picture']==='Visual review required' && $result['review_required']===true,'profile picture must remain a human review signal');
portal_expect($result['term']==='First Semester 2024-2025' && count($result['attempts'])===1,'term and unique attempt not associated');
$normalizedName=petition_record_match_tsv(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Data Mining and Analytics']],true,'  JANE   DOE  '),$subject,$student);
portal_expect($normalizedName['identity_state']==='matched','case or whitespace normalization failed');

// A cropped first table may begin above its visible header. Header words can
// also land on adjacent OCR y-coordinates, and Comp. may have no cell value.
$splitHeader=["level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext"];
$splitHeader[]=portal_tsv_word(1,1,1,10,5,'EVSU');
$splitHeader[]=portal_tsv_word(1,1,2,10,28,'Jane Doe');
$splitHeader[]=portal_tsv_word(1,1,3,10,51,'BSIT');
foreach ([['5.0',100,'IT 353','Data Mining and Analytics',110],['2.8',100,'CCNA 313','Scaling Networks',300]] as [$grade,$x,$code,$title,$y]) {
    $ln=$y===110?4:10;
    $splitHeader[]=portal_tsv_word(1,2,$ln,$x,$y,$grade);
    foreach (preg_split('/\s+/',$code) as $i=>$part) $splitHeader[]=portal_tsv_word(1,2,$ln,300+$i*36,$y,$part);
    $splitHeader[]=portal_tsv_word(1,2,$ln,400,$y,'2B');
    foreach (preg_split('/\s+/',$title) as $i=>$part) $splitHeader[]=portal_tsv_word(1,2,$ln,540+$i*65,$y,$part);
}
$splitHeader[]=portal_tsv_word(1,3,5,10,148,'Course: OC BSIT, AY: 2023-2024,');
$splitHeader[]=portal_tsv_word(1,3,5,290,148,'Sem: 2');
foreach ([['Grade',100,180],['Comp.',200,182],['Code',300,180],['Sec.',400,182],['Description',600,180]] as [$word,$x,$y]) $splitHeader[]=portal_tsv_word(1,4,6,$x,$y,$word);
$splitParsed=petition_record_match_tsv(implode("\n",$splitHeader)."\n",$subject,$student);
portal_expect(count($splitParsed['detected_rows'])===2,'independent row extraction or split header clustering failed');
portal_expect($splitParsed['detected_rows'][0]['year']==='' && $splitParsed['detected_rows'][0]['semester']==='','missing first-table term was invented');
portal_expect($splitParsed['detected_rows'][1]['year']==='2023-2024' && $splitParsed['detected_rows'][1]['semester']==='Second Semester','numeric Sem label/year context was not parsed');

$asterisk=petition_record_match_tsv(portal_fixture([['grade'=>'2.5','code'=>'IT 353 (*)','section'=>'3C','title'=>'Data Mining and Analytics']]),$subject,$student);
portal_expect($asterisk['grade']==='2.5','portal asterisk annotation changed subject identity');
 $wrapped=petition_record_match_tsv(portal_fixture([['grade'=>'2.5','code'=>'IT 353','section'=>'3C','title'=>'Data Mining and Analytics','wrap_at'=>2]]),$subject,$student);
portal_expect($wrapped['grade']==='2.5','wrapped subject description was not reconstructed');

portal_reject(portal_fixture([['grade'=>'5.0','code'=>'IT 353A','title'=>'Data Mining and Analytics']]),$subject,$student,'similar suffixed code was accepted');
portal_reject(portal_fixture([['grade'=>'5.0','code'=>'CCNA 313','title'=>'Data Mining and Analytics']]),['subject_code'=>'IT 313','subject_name'=>'Data Mining and Analytics'],$student,'neighboring similar code was accepted');
portal_reject(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Other Course']]),$subject,$student,'conflicting description was accepted');
portal_reject(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Data Analytics']]),$subject,$student,'same code with a different historical/revised title was merged');
portal_reject(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Data Mining']]),$subject,$student,'truncated description was accepted');

$multiple=petition_record_match_tsv(portal_fixture([
    ['grade'=>'5.0','code'=>'IT 353','section'=>'3C','title'=>'Data Mining and Analytics'],
    ['grade'=>'2.5','code'=>'IT 353','section'=>'3C','title'=>'Data Mining and Analytics','term'=>'Second Semester 2023-2024'],
]),$subject,$student);
portal_expect($multiple['ambiguous'] && str_contains($multiple['grade'],'Multiple attempts') && count($multiple['attempts'])===2,'multiple attempts were reduced to one grade');
portal_expect($multiple['attempts'][0]['term']==='First Semester 2024-2025' && $multiple['attempts'][1]['term']==='Second Semester 2023-2024','attempts lost separate historical term associations');

$partial=petition_record_match_tsv(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Data Mining and Analytics']],true,'Jane'),$subject,$student);
portal_expect($partial['identity_state']==='partial' && $partial['review_required'],'partial displayed name did not require review');
$identityConflict = static function (string $name, string $program) use ($subject, $student): void {
    try {
        petition_record_match_tsv(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Other title']],true,$name,$program),$subject,$student,true);
    } catch (PetitionGradeIdentityConflict) { return; }
    throw new RuntimeException('Explicit owner/program mismatch was not blocked before the subject match');
};
$identityConflict('John Smith', 'BSIT');
$identityConflict('Jane Doe', 'BSCS');
 $notDetected=petition_record_match_tsv(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Data Mining and Analytics']],true,''),$subject,$student);
portal_expect($notDetected['identity_state']==='not_detected' && $notDetected['check_allowed'] && $notDetected['review_required'],'missing account name must remain visible for authorized review without creating verification');
portal_reject(portal_fixture([['grade'=>'5.0','code'=>'IT 353','title'=>'Data Mining and Analytics']],true,'Jane Doe','OC BSCS'),$subject,$student,'different academic program was accepted');

$missingTerm=petition_record_match_tsv(portal_fixture([['grade'=>'INC','code'=>'IT 353','title'=>'Data Mining and Analytics']],false),$subject,$student);
portal_expect($missingTerm['ambiguous'] && $missingTerm['attempts'][0]['outcome']==='Incomplete','missing historical term or INC interpretation was mishandled');
portal_reject("level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n",$subject,$student,'empty OCR layout was accepted');
$exact = petition_record_match_tsv(portal_fixture([
    ['grade'=>'5.0','code'=>'IT 353','title'=>'Systems Integration and Architecture'],
    ['grade'=>'INC','completion_grade'=>'1,50','code'=>'IT-353','section'=>'3C','title'=>'Data Mining & Analytics'],
    ['grade'=>'2.5','code'=>'IT 353 (*)','title'=>'Data Mining and Analytics','term'=>'Second Semester 2023-2024','wrap_at'=>2],
]),['subject_code'=>'IT 353','subject_name'=>'Data Mining and Analytics'],$student,true);
// An ampersand is punctuation, not the word "and". Only the exact normalized wrapped row counts.
portal_expect(array_column($exact['attempts'],'grade') === ['2.5'], 'historical TSV accepted a different normalized title');
$exactMultiple = petition_record_match_tsv(portal_fixture([
    ['grade'=>'INC','completion_grade'=>'1,50','code'=>'IT-353','section'=>'3C','title'=>'DATA MINING AND ANALYTICS'],
    ['grade'=>'2.5','code'=>'IT 353 (*)','title'=>'Data Mining and Analytics','term'=>'Second Semester 2023-2024','wrap_at'=>2],
]),$subject,$student,true);
portal_expect(array_column($exactMultiple['attempts'],'grade') === ['INC','2.5'] && $exactMultiple['ambiguous']
    && $exactMultiple['attempts'][0]['completion_grade'] === '1.50' && $exactMultiple['attempts'][0]['section'] === '3C', 'TSV attempts or context were collapsed');
$strictReject = static function (array $row, string $expected) use ($subject, $student): void {
    try { petition_record_match_tsv(portal_fixture([$row]),$subject,$student,true); }
    catch (DomainException $error) {
        portal_expect($error instanceof $expected, 'Wrong exception for strict TSV rejection: '.get_class($error));
        return;
    }
    throw new RuntimeException('Ambiguous or conflicting TSV row accepted');
};
$strictReject(['grade'=>'2.5','code'=>'IT 353','title'=>'Data Mining and Analytics II','wrap_at'=>4], PetitionGradeSubjectMismatch::class);
$strictReject(['grade'=>'2.5','extra_grade'=>'5.0','code'=>'IT 353','title'=>'Data Mining and Analytics'], PetitionGradeRowIncomplete::class);
$strictReject(['grade'=>'2.5','code'=>'IT 333','title'=>'Data Mining and Analytics'], PetitionGradeSubjectMismatch::class);
$strictReject(['grade'=>'2.5','code'=>'IT 353','title'=>'Data Mining'], PetitionGradeRowIncomplete::class);
echo "PASS: positional table, exact codes and prerequisite titles, attempts, terms, name/program states, and incomplete handling.\n";
