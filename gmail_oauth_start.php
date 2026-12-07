<?php
session_start();
if (!isset($_SESSION['email']) || ($_SESSION['role'] ?? '') !== 'ADMIN') { http_response_code(403); exit('Admin login required.'); }
$clientId = getenv('PETPOINT_GOOGLE_CLIENT_ID') ?: '';
$redirectUri = getenv('PETPOINT_GOOGLE_REDIRECT_URI') ?: 'https://petpoint1-production.up.railway.app/gmail_oauth_callback.php';
if ($clientId === '') { http_response_code(500); exit('Google OAuth client ID is not configured.'); }
$_SESSION['gmail_oauth_state'] = bin2hex(random_bytes(24));
$params = ['client_id'=>$clientId,'redirect_uri'=>$redirectUri,'response_type'=>'code','scope'=>'https://www.googleapis.com/auth/gmail.send','access_type'=>'offline','prompt'=>'consent','state'=>$_SESSION['gmail_oauth_state']];
header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
exit;
?>
