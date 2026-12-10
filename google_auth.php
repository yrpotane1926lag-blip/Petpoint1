<?php
session_start();
require_once 'config.php';
require_once 'google_identity.php';

function googleAuthFail(string $message): never
{
    $_SESSION['login_error'] = $message;
    $_SESSION['active_form'] = 'login';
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
if ($clientId === '' || !is_string($postedCsrf) || !is_string($sessionCsrf) || !hash_equals($sessionCsrf, $postedCsrf)) {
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
if ($user) {
    if (!(int) $user['email_verified']) {
        $verifyExisting = $conn->prepare("UPDATE users SET email_verified = 1 WHERE id = ?");
        $verifyExisting->bind_param("i", $user['id']);
        $verifyExisting->execute();
    }
} else {
    $name = trim((string) ($claims['name'] ?? 'PetPoint User'));
    $randomPassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $role = 'USER';
    $insertUser = $conn->prepare("INSERT INTO users (name, email, password, role, email_verified) VALUES (?, ?, ?, ?, 1)");
    $insertUser->bind_param("ssss", $name, $email, $randomPassword, $role);
    $insertUser->execute();
    $user = ['id' => $conn->insert_id, 'name' => $name, 'email' => $email, 'role' => $role];
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];
$_SESSION['name'] = $user['name'];
$_SESSION['email'] = $user['email'];
$_SESSION['role'] = strtoupper($user['role']);
unset($_SESSION['google_login_csrf']);
header($_SESSION['role'] === 'ADMIN' ? 'Location: admin.php' : 'Location: adopt.php');
exit();
