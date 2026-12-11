<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';
$pageRole='cashier'; require dirname(__DIR__).'/app/page.php';
if(env('GPC_ACCOUNTING_APPROVAL_REQUIRED','0')!=='1'){http_response_code(404);exit('Payment confirmation is unavailable.');}
require_once dirname(__DIR__).'/app/group_payments.php';
$paymentId=filter_var($_GET['payment_id']??'',FILTER_VALIDATE_INT);
$row=$paymentId?query("SELECT pay.payment_id,pay.amount,pay.currency,pay.provider,pay.provider_transaction_id,pay.status,pay.paid_at,pay.verified_at,pay.receipt_reference,
        pc.confirmation_reference,pc.payment_method,st.student_id,st.student_number,st.first_name,st.last_name,g.group_id,g.reference_no,s.subject_code,s.subject_name,fa.amount AS assessed_amount,fa.group_assessment_id
    FROM payments pay JOIN fee_assessments fa ON fa.assessment_id=pay.assessment_id JOIN petitions p ON p.petition_id=fa.petition_id
    JOIN students st ON st.student_id=p.student_id JOIN petition_groups g ON g.group_id=p.group_id JOIN subjects s ON s.subject_id=p.subject_id
    LEFT JOIN payment_confirmations pc ON pc.payment_id=pay.payment_id AND pc.student_id=st.student_id
    WHERE pay.payment_id=? AND fa.status='issued' AND pay.status='paid' AND pay.verified_at IS NOT NULL AND pay.currency='PHP'",[(int)$paymentId])->fetch():false;
if(!$row){http_response_code(404);exit('Payment confirmation not found.');}
$groups=cashier_group_payment_summaries('', ''); $authorized=false;
foreach($groups as $group) if((int)$group['group_id']===(int)$row['group_id']&&(int)$group['group_assessment_id']===(int)$row['group_assessment_id']){$authorized=true;break;}
if(!$authorized){http_response_code(404);exit('Payment confirmation not found.');}
$reference=(string)($row['confirmation_reference']?:'EVSU-PAY-'.str_pad((string)$row['payment_id'],10,'0',STR_PAD_LEFT));
$paid=money_cents((string)query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE assessment_id=(SELECT assessment_id FROM payments WHERE payment_id=?) AND status='paid' AND verified_at IS NOT NULL",[(int)$paymentId])->fetchColumn());
$outstanding=max(0,money_cents((string)$row['assessed_amount'])-$paid); $simulated=in_array($row['provider'],['evsu_mock_test','paymongo_test','maya_sandbox'],true);
require_once dirname(__DIR__).'/vendor/tcpdf/tcpdf.php';
$pdf=new TCPDF('P','mm','A4',true,'UTF-8',false);$pdf->SetCreator('EVSU Petition System');$pdf->SetTitle('Payment Confirmation '.$reference);$pdf->SetPrintHeader(false);$pdf->SetPrintFooter(false);$pdf->SetMargins(18,18,18);$pdf->AddPage();$pdf->SetFont('dejavusans','B',17);$pdf->SetTextColor(128,0,32);$pdf->Cell(0,10,'EVSU PAYMENT CONFIRMATION',0,1,'C');
$warning=$simulated?"SIMULATED TEST PAYMENT CONFIRMATION\nNOT AN OFFICIAL UNIVERSITY RECEIPT — NO FUNDS TRANSFERRED":"SYSTEM PAYMENT CONFIRMATION\nNOT AN OFFICIAL UNIVERSITY RECEIPT";
$html='<div style="border:1px solid #800020;padding:10px;text-align:center;color:#800020;font-weight:bold">'.nl2br(e($warning)).'</div><br><table cellpadding="7" border="1">';
$items=['Confirmation reference'=>$reference,'Petition group'=>$row['reference_no'],'Student'=>$row['first_name'].' '.$row['last_name'].' ('.$row['student_number'].')','Subject'=>$row['subject_code'].' — '.$row['subject_name'],'Individual assessed amount'=>'PHP '.number_format((float)$row['assessed_amount'],2,'.',','),'Verified amount paid'=>'PHP '.number_format((float)$row['amount'],2,'.',','),'Remaining balance'=>'PHP '.number_format($outstanding/100,2,'.',','),'Payment method'=>$row['payment_method']?:$row['provider'],'Transaction reference'=>$row['provider_transaction_id']?:'Not applicable','Institutional receipt reference'=>$row['receipt_reference']?:'None recorded','Verified at'=>app_display_datetime((string)$row['verified_at'])];
foreach($items as $label=>$value)$html.='<tr><td width="38%"><b>'.e($label).'</b></td><td>'.e((string)$value).'</td></tr>';$html.='</table><p>This system-generated confirmation is not an official university receipt.</p>';$pdf->writeHTML($html,true,false,true,false,'');$pdf->Output('payment-confirmation-'.$reference.'.pdf',($_GET['download']??'')==='1'?'D':'I');exit;
