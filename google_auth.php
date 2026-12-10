<?php
session_start();
require_once 'config.php';
require_once 'google_identity.php';

function googleSignupResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
}

$signupPreview = ($_POST['flow'] ?? '') === 'signup';

function googleAuthFail(string $message, string $form = 'login'): never
{
    if (($_POST['flow'] ?? '') === 'signup') {
        googleSignupResponse(['error' => $message], 400);
    }
    $_SESSION[$form . '_error'] = $message;
    $_SESSION['active_form'] = $form;
    header('Location: index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    googleAuthFail('Start Google sign-in from the PetPoint login page.');
}

$clientId = getenv('PETPOINT_GOOGLE_CLIENT_ID') ?: '';
$postedCsrf = $_POST['csrf_token'] ?? '';
$sessionCsrf = $_SESSION['google_login_csrf'] ?? '';
$credential = $_POST['credential'] ?? '';
if ($clientId === '' || !is_string($postedCsrf) || !is_string($sessionCsrf) || $sessionCsrf === '' || !hash_equals($sessionCsrf, $postedCsrf)) {
    googleAuthFail('Google sign-in is not configured or the request expired.');
}

$claims = googleVerifyIdToken(is_string($credential) ? $credential : '', $clientId);
if ($claims === false) {
    googleAuthFail('Google could not verify this account. Use a Google account with a verified email and try again.');
}
$email = $claims['email'];

$findUser = $conn->prepare("SELECT id, name, email, role, email_verified FROM users WHERE email = ? LIMIT 1");
$findUser->bind_param("s", $email);
$findUser->execute();
$user = $findUser->get_result()->fetch_assoc();
if ($signupPreview) {
    googleSignupResponse([
        'registered' => (bool) $user,
        'email' => $email,
        'name' => $user ? '' : trim((string) ($claims['name'] ?? '')),
    ]);
}
if (!$user) {
    $_SESSION['google_signup_hint'] = ['name' => trim((string) ($claims['name'] ?? '')), 'email' => $email];
    googleAuthFail('This Google email is not registered with PetPoint. Sign up and verify your email before signing in.', 'signup');
}
if (!(int) $user['email_verified']) {
    $_SESSION['pending_verification_email'] = $user['email'];
    $_SESSION['pending_verification_name'] = $user['name'];
    $_SESSION['verification_notice'] = 'Finish signing up by verifying your email before you sign in.';
    $_SESSION['verification_notice_type'] = 'info';
    header('Location: verify_email.php');
    exit();
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['name'] = $user['name'];
$_SESSION['email'] = $user['email'];
$_SESSION['role'] = strtoupper($user['role']);
unset($_SESSION['google_login_csrf']);
header($_SESSION['role'] === 'ADMIN' ? 'Location: admin.php' : 'Location: adopt.php');
exit();
