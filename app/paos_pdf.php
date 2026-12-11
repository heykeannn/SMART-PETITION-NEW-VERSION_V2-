<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once dirname(__DIR__) . '/vendor/tcpdf/tcpdf.php';

/** Recreates the approved EVSU-ACA-F-012 paper form with database snapshots. */
function paos_render_pdf(array $data): string {
    $pdf = new TCPDF('P','pt',[612,1008],true,'UTF-8',false);
    $pdf->SetCreator('EVSU Petition System');
    $pdf->SetTitle('PAOS ' . $data['control_no']);
    $pdf->SetSubject('Petition and Agreement to Offer A Course or Subject');
    $pdf->SetPrintHeader(false);
    $pdf->SetPrintFooter(false);
    $pdf->SetMargins(45,65,45);
    $pdf->SetAutoPageBreak(false);
    $pdf->setFontSubsetting(true);
    $pdf->AddPage();
    paos_pdf_watermark($pdf);

    paos_pdf_header($pdf,$data);
    $pdf->SetFont('dejavusans','B',9);
    $pdf->SetXY(48,204);
    $pdf->Cell(510,16,'TO WHOM IT MAY CONCERN:');
    $pdf->SetFont('dejavusans','',8.6);
    $pdf->SetXY(60,226);
    $pdf->MultiCell(500,0,'THIS IS TO CERTIFY that an agreement has been entered into by and between the undersigned petitioner(s) and the Administrator of the Eastern Visayas State University - Ormoc City Campus, on the conditions as follows:',0,'L');
    $terms = [
        '1. That the undersigned petitioner(s) request that EVSU Administration offer the subject (course number and title) shown below.',
        '2. That the abovementioned subject be offered on condition that the undersigned petitioner(s) pay(s) the assessed amount: ' . paos_financial_text($data) . '.',
        '3. That in case there is sufficient number of enrollees of the above-cited subject, a special class be created provided the petitioner(s) pay(s) the additional amount stated in item 2 for overhead expenses and salary of the instructor.',
    ];
    $y = 270;
    foreach ($terms as $term) {
        $pdf->SetXY(60,$y);
        $height = max(12,$pdf->getStringHeight(495,$term));
        $pdf->MultiCell(495,$height,$term,0,'L');
        $y += $height + 4;
    }
    $pdf->SetXY(60,$y + 3);
    $pdf->Cell(495,15,'Done this ______ day of ______________ 20____.');

    $detailsY = max(430,$y + 26);
    $leftX = 48; $valueX = 145;
    $details = [
        ['SUBJECT',$data['subject_code'] . ' - ' . $data['subject_name']],
        ['UNITS',(string)$data['units']],
        ['SEMESTER',$data['semester']],
        ['SCHOOL YEAR',$data['academic_year']],
        ['TIME',$data['time'] ?? ''],
        ['DAYS',$data['days'] ?? ''],
        ['ROOM',$data['room'] ?? ''],
    ];
    $rowY = $detailsY;
    foreach ($details as $item) {
        $rowY = paos_pdf_field($pdf,$leftX,$valueX,$rowY,$item[0],$item[1]);
    }

    $petitionX = 355; $petitionWidth = 207;
    $pdf->SetXY($petitionX,$detailsY - 2);
    $pdf->SetFont('dejavusans','B',9);
    $pdf->Cell($petitionWidth,20,'PETITION /S');
    $listY = $detailsY + 22;
    $rendered = paos_pdf_petitioners($pdf,$data['petitioners'],$petitionX,$listY,1,$petitionWidth,668);
    if ($rendered < count($data['petitioners'])) {
        $pdf->SetFont('dejavusans','I',7);
        $pdf->SetXY($petitionX,674);
        $pdf->Cell($petitionWidth,12,'Continued on the following page(s).');
    }

    paos_pdf_signatures($pdf,$data);
    paos_pdf_footer($pdf,$data);

    $remaining = array_slice($data['petitioners'],$rendered);
    $number = $rendered + 1;
    while ($remaining) {
        $pdf->AddPage();
        paos_pdf_watermark($pdf);
        paos_pdf_header($pdf,$data);
        $pdf->SetXY(48,208);
        $pdf->SetFont('dejavusans','B',10);
        $pdf->Cell(505,20,'PETITION /S - CONTINUED');
        $before = count($remaining);
        $drawn = paos_pdf_petitioners($pdf,$remaining,48,236,$number,505,900);
        if ($drawn < 1) $drawn = 1;
        $remaining = array_slice($remaining,$drawn);
        $number += $drawn;
        paos_pdf_footer($pdf,$data);
        if ($drawn === $before && $remaining) {
            // Defensive guard: never loop forever on an unrenderable entry.
            $remaining = array_slice($remaining,1);
            $number++;
        }
    }
    return $pdf->Output('', 'S');
}

/** Draw the EVSU logo as a faint page-centered background before page content. */
function paos_pdf_watermark(TCPDF $pdf): void {
    $logo = dirname(__DIR__) . '/assets/icons/evsu_paos_watermark.png';
    if (!is_file($logo)) return;

    $pageWidth = 612.0;
    $pageHeight = 1008.0;
    $size = $pageWidth * 0.70;
    $x = ($pageWidth - $size) / 2;
    $y = ($pageHeight - $size) / 2;

    $pdf->setAlpha(0.10);
    $pdf->Image($logo,$x,$y,$size,$size,'PNG');
    $pdf->setAlpha(1.0);
}

function paos_financial_text(array $data): string {
    $finance = $data['finance'] ?? null;
    if (!$finance) return '____________________________';
    $formula = (string)($finance['formula'] ?? '');
    $total = '₱' . paos_pdf_money($finance['total_amount']);
    $perStudent = (string)($finance['per_student'] ?? '');
    $count = (int)($finance['student_count'] ?? 0);
    $text = $formula !== '' ? $formula . ' = ' . $total : 'certified total ' . $total;
    if ($count > 0) $text .= '; ' . $count . ' petitioners';
    if ($perStudent !== '') $text .= '; ' . $perStudent;
    return $text;
}

function paos_pdf_money(mixed $value): string {
    $raw = trim((string)$value);
    if (!preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',$raw,$parts)) {
        throw new DomainException('Invalid stored PAOS currency amount.');
    }
    $cents = str_pad($parts[2] ?? '',2,'0');
    return number_format((int)$parts[1],0,'.',',') . '.' . $cents;
}

function paos_pdf_field(TCPDF $pdf, int $labelX, int $valueX, float $y, string $label, string $value): float {
    $pdf->SetXY($labelX,$y);
    $pdf->SetFont('dejavusans','',8.4);
    $pdf->Cell(90,18,$label);
    $pdf->SetXY($valueX,$y);
    $pdf->SetFont('dejavusans','B',8.2);
    $height = max(16,$pdf->getStringHeight(193,$value !== '' ? $value : ' '));
    $pdf->MultiCell(193,$height,$value,0,'L');
    $pdf->SetDrawColor(90,90,90);
    $pdf->Line($valueX,$y + $height,$valueX + 193,$y + $height);
    return $y + max(22,$height + 4);
}

function paos_pdf_petitioners(TCPDF $pdf, array $petitioners, int $x, int $y, int $start, int $width, int $bottom): int {
    $drawn = 0;
    foreach ($petitioners as $index=>$student) {
        $line = ($start + $index) . '. ' . $student['student_number'] . ' – ' . $student['name'];
        $pdf->SetFont('dejavusans','',7.6);
        $height = max(12,$pdf->getStringHeight($width,$line));
        if ($y + $height > $bottom) break;
        $pdf->SetXY($x,$y);
        $pdf->MultiCell($width,$height,$line,0,'L');
        $y += $height + 3;
        $drawn++;
    }
    return $drawn;
}

function paos_pdf_signatures(TCPDF $pdf, array $data): void {
    $s = $data['signatories'] ?? [];
    paos_pdf_signature($pdf,48,686,(string)($s['instructor'] ?? ''),'Instructor/Professor');
    $pdf->SetXY(48,716); $pdf->SetFont('dejavusans','',7.6); $pdf->Cell(300,12,'Verified:');
    paos_pdf_signature($pdf,48,728,(string)($s['department_head'] ?? ''),'HEAD');
    $pdf->SetXY(48,758); $pdf->SetFont('dejavusans','',7.6); $pdf->Cell(300,12,'Commutation Certified by:');
    paos_pdf_signature($pdf,48,770,(string)($s['accounting'] ?? ''),'School Accountant');
    $pdf->SetXY(48,800); $pdf->SetFont('dejavusans','',7.6); $pdf->Cell(300,12,'RECOMMENDING APPROVAL:');
    paos_pdf_signature($pdf,48,812,(string)($s['campus_director'] ?? ''),'Campus Director, EVSU-OC');
    paos_pdf_signature($pdf,48,838,(string)($s['vpaa'] ?? ''),'Vice-President for Academic Affairs');
    $pdf->SetXY(48,868); $pdf->SetFont('dejavusans','',7.6); $pdf->Cell(300,12,'APPROVED:');
    paos_pdf_signature($pdf,48,880,(string)($s['university_president'] ?? ''),'University President');
}

function paos_pdf_signature(TCPDF $pdf, int $x, int $y, string $name, string $label): void {
    $pdf->SetXY($x,$y);
    $pdf->SetFont('dejavusans','B',8);
    $text = $name !== '' ? mb_strtoupper($name) : '____________________________';
    $pdf->Cell(340,12,$text);
    $pdf->SetDrawColor(60,60,60);
    $pdf->Line($x,$y + 12,$x + max(120,$pdf->GetStringWidth($text) + 4),$y + 12);
    $pdf->SetXY($x,$y + 12);
    $pdf->SetFont('dejavusans','',7.2);
    $pdf->Cell(340,10,$label);
}

function paos_pdf_header(TCPDF $pdf, array $data): void {
    $pdf->SetDrawColor(30,30,30);
    $pdf->SetLineWidth(0.8);
    $pdf->Rect(45,62,522,128);
    $pdf->Line(133,62,133,190);
    $logo = dirname(__DIR__) . '/assets/icons/evsu_logo_paos.jpg';
    if (is_file($logo)) $pdf->Image($logo,58,88,62,62,'JPG');
    $pdf->SetXY(136,68);
    $pdf->SetFont('dejavusans','B',11);
    $pdf->Cell(427,18,'EASTERN VISAYAS STATE UNIVERSITY',0,1,'C');
    $pdf->SetX(136);
    $pdf->SetFont('dejavusans','B',9);
    $pdf->Cell(427,14,'ORMOC CAMPUS',0,1,'C');
    $pdf->Line(133,104,567,104);
    $pdf->Line(360,104,360,190);
    $pdf->SetXY(138,116);
    $pdf->SetFont('dejavusans','B',10);
    $pdf->MultiCell(218,22,'Title of Form: Petition and Agreement to Offer A Course or Subject',0,'C');
    $date = app_display_date((string)($data['document_date'] ?? ''));
    $labels = [
        ['Control No.',(string)($data['form_id'] ?? 'EVSU-ACA-F-012')],
        ['Revision No.',(string)($data['form_revision'] ?? '0')],
        ['Date',$date],
    ];
    $y = 108;
    foreach ($labels as [$label,$value]) {
        $pdf->SetXY(363,$y);
        $pdf->SetFont('dejavusans','B',8);
        $pdf->Cell(89,25,$label);
        $pdf->SetXY(452,$y);
        $pdf->SetFont('dejavusans','',8);
        $pdf->Cell(112,25,$value);
        $y += 27;
        if ($y < 188) $pdf->Line(360,$y,567,$y);
    }
    $pdf->SetLineWidth(0.2);
    $pdf->SetXY(46,190);
    $pdf->SetFont('dejavusans','',7);
    $pdf->Cell(520,13,'PAOS Control Number: ' . $data['control_no'] . '   |   System Version ' . (int)$data['version_no']);
}

function paos_pdf_footer(TCPDF $pdf, array $data): void {
    $pdf->SetXY(45,914);
    $pdf->SetFont('dejavusans','',6.8);
    $pdf->SetFont('dejavusans','I',7.2);
    $pdf->Cell(522,13,'“Building Globally Competitive Professionals”',0,0,'C');
    $pdf->SetXY(45,958);
    $pdf->SetFont('dejavusans','',6.2);
    $pdf->Cell(522,11,'Electronically populated names identify recorded actors; this document contains no digital signatures.',0,0,'C');
    $pdf->SetXY(45,974);
    $pdf->Cell(522,10,$data['control_no'] . '   |   Page ' . $pdf->getPage() . ' of ' . $pdf->getAliasNbPages(),0,0,'R');
}
