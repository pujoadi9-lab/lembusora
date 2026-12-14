<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function reply(array $data, int $code=200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/*
 * Configure these server-side. Do NOT commit the secret into source control.
 * Example Apache/XAMPP environment variables:
 * PUSHER_APP_ID, PUSHER_APP_KEY, PUSHER_APP_SECRET, PUSHER_CLUSTER
 */
if (empty($_SESSION['admin_logged_in'])) {
    reply(['status'=>'error','message'=>'Akses admin diperlukan'],401);
}

$appId = getenv('PUSHER_APP_ID') ?: '';
$appKey = getenv('PUSHER_APP_KEY') ?: '';
$appSecret = getenv('PUSHER_APP_SECRET') ?: '';
$cluster = getenv('PUSHER_CLUSTER') ?: 'ap1';

if ($appId === '' || $appKey === '' || $appSecret === '') {
    reply([
        'status'=>'error',
        'message'=>'Pusher server belum dikonfigurasi. Isi PUSHER_APP_ID, PUSHER_APP_KEY, dan PUSHER_APP_SECRET di environment server.'
    ],503);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) $input = $_POST;

$channel = trim((string)($input['channel'] ?? ''));
$event = trim((string)($input['event'] ?? ''));

if ($channel === '' || $event === '') {
    reply(['status'=>'error','message'=>'Channel dan event wajib diisi.'],422);
}

/* Prevent arbitrary external channel/event abuse. */
if (!preg_match('/^[A-Za-z0-9_\\-\\.]{1,200}$/',$channel) ||
    !preg_match('/^[A-Za-z0-9_\\-\\.]{1,100}$/',$event)) {
    reply(['status'=>'error','message'=>'Format channel/event tidak valid.'],422);
}

$payload = [
    'name'=>$event,
    'channels'=>[$channel],
    'data'=>json_encode($input['data'] ?? [],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)
];

$body = json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
$timestamp = time();
$path = "/apps/{$appId}/events";
$bodyMd5 = md5($body);
$stringToSign =
    "POST\n{$path}\nauth_key={$appKey}&auth_timestamp={$timestamp}&auth_version=1.0&body_md5={$bodyMd5}";
$signature = hash_hmac('sha256',$stringToSign,$appSecret);

$url = "https://api-{$cluster}.pusher.com{$path}?" . http_build_query([
    'auth_key'=>$appKey,
    'auth_timestamp'=>$timestamp,
    'auth_version'=>'1.0',
    'body_md5'=>$bodyMd5,
    'auth_signature'=>$signature
]);

$ch = curl_init($url);
curl_setopt_array($ch,[
    CURLOPT_RETURNTRANSFER=>true,
    CURLOPT_POST=>true,
    CURLOPT_POSTFIELDS=>$body,
    CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
    CURLOPT_CONNECTTIMEOUT=>5,
    CURLOPT_TIMEOUT=>10
]);

$response = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = (int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
curl_close($ch);

if ($response === false || $curlError !== '') {
    reply(['status'=>'error','message'=>'Pusher request gagal.','detail'=>$curlError],502);
}

if ($httpCode < 200 || $httpCode >= 300) {
    reply([
        'status'=>'error',
        'message'=>'Pusher menolak event.',
        'http_code'=>$httpCode
    ],502);
}

reply(['status'=>'success','message'=>'Event triggered successfully']);
