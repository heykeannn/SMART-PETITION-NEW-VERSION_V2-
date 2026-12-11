<?php
declare(strict_types=1);
// Provider callbacks authenticate with HitPay's raw-body HMAC, not a browser CSRF token/session.
require_once dirname(__DIR__).'/app/config.php';
require_once dirname(__DIR__).'/app/hitpay.php';
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { http_response_code(405); echo '{"error":"method_not_allowed"}'; exit; }
$raw=file_get_contents('php://input') ?: '';
$signature=(string)($_SERVER['HTTP_HITPAY_SIGNATURE']??'');
if ($raw==='' || strlen($raw)>65536 || !hitpay_verify_webhook($raw,$signature)) { http_response_code(401); echo '{"error":"unauthorized"}'; exit; }
$eventType=strtolower((string)($_SERVER['HTTP_HITPAY_EVENT_TYPE']??''));
$eventObject=strtolower((string)($_SERVER['HTTP_HITPAY_EVENT_OBJECT']??''));
if ($eventType!=='completed' || $eventObject!=='payment_request') {
    http_response_code(204); exit;
}
$event=json_decode($raw,true);
if (!is_array($event)) { http_response_code(400); echo '{"error":"invalid_payload"}'; exit; }
$requestId=(string)($event['id']??$event['payment_request_id']??'');
try {
    if ($requestId==='') throw new DomainException('Payment request id missing.');
    $result=hitpay_reconcile_request($requestId,'webhook',$raw);
    http_response_code(200); echo json_encode(['received'=>true,'status'=>$result['status']]);
} catch (DomainException $error) {
    hitpay_audit(null,'webhook','unmatched',$raw); http_response_code(202); echo '{"received":true}';
} catch (Throwable $error) {
    http_response_code(503); echo '{"error":"temporarily_unavailable"}';
}
