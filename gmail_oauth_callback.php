<?php
session_start();
if (!isset($_SESSION['email']) || ($_SESSION['role'] ?? '') !== 'ADMIN') { http_response_code(403); exit('Admin login required.'); }
$state = $_GET['state'] ?? '';
if (!is_string($state) || empty($_SESSION['gmail_oauth_state']) || !hash_equals($_SESSION['gmail_oauth_state'], $state)) { http_response_code(400); exit('OAuth state check failed. Restart authorization from the admin account.'); }
unset($_SESSION['gmail_oauth_state']);
if (!empty($_GET['error']) || empty($_GET['code'])) { http_response_code(400); exit('Google authorization was cancelled or failed.'); }
$values = ['code'=>$_GET['code'],'client_id'=>getenv('PETPOINT_GOOGLE_CLIENT_ID') ?: '', 'client_secret'=>getenv('PETPOINT_GOOGLE_CLIENT_SECRET') ?: '', 'redirect_uri'=>getenv('PETPOINT_GOOGLE_REDIRECT_URI') ?: 'https://petpoint1-production.up.railway.app/gmail_oauth_callback.php','grant_type'=>'authorization_code'];
$ctx = stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/x-www-form-urlencoded\r\n",'content'=>http_build_query($values),'timeout'=>15,'ignore_errors'=>true],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
$response = @file_get_contents('https://oauth2.googleapis.com/token', false, $ctx);
$tokens = is_string($response) ? json_decode($response, true) : null;
$statusLine = $http_response_header[0] ?? '';
preg_match('/\s(\d{3})\s/', $statusLine, $statusMatch);
$status = (int) ($statusMatch[1] ?? 0);
if (!is_array($tokens) || $status < 200 || $status >= 300) {
    $error = is_array($tokens) ? (string) ($tokens['error'] ?? 'token_exchange_failed') : 'no_response';
    $description = is_array($tokens) ? (string) ($tokens['error_description'] ?? '') : '';
    error_log('[PetPoint Gmail OAuth] Token exchange failed: ' . $error . ($description !== '' ? ' - ' . $description : ''));
    http_response_code(502);
    exit('Google token exchange failed: ' . htmlspecialchars($error . ($description !== '' ? ' - ' . $description : ''), ENT_QUOTES, 'UTF-8') . '. Check Railway client ID, client secret, and exact redirect URI.');
}
if (empty($tokens['refresh_token'])) {
    error_log('[PetPoint Gmail OAuth] Google token exchange succeeded but returned no refresh token.');
    http_response_code(502);
    exit('Google authorized the request but did not issue a refresh token. Remove PetPoint access from your Google Account, then restart authorization with prompt=consent.');
}
header('Content-Type: text/plain; charset=utf-8');
echo "Authorization succeeded. Copy the refresh token to Railway as PETPOINT_GMAIL_REFRESH_TOKEN. Keep it secret.\n\n" . $tokens['refresh_token'];
?>
