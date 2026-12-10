<?php
session_start();
require_once 'config.php';
require_once 'mailer.php';
require_once 'google_identity.php';

function redirectWithError(string $type, string $message): void
{
    $_SESSION[$type . '_error'] = $message;
    $_SESSION['active_form'] = $type;
    header("Location: index.php");
    exit();
}

function petPointUrl(string $page, array $query = []): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['SERVER_NAME'] ?? 'localhost';
    $directory = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $encodedDirectory = implode('/', array_map('rawurlencode', array_filter(explode('/', $directory), 'strlen')));
    $path = ($encodedDirectory !== '' ? '/' . $encodedDirectory : '') . '/' . rawurlencode($page);
    return $scheme . '://' . $host . $path . ($query ? '?' . http_build_query($query) : '');
}

function issueEmailVerification(mysqli $conn, int $userId, string $name, string $email): bool
{
    $invalidate = $conn->prepare("UPDATE email_verification_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
    $invalidate->bind_param("i", $userId);
    $invalidate->execute();

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $saveToken = $conn->prepare("INSERT INTO email_verification_tokens (user_id, token_hash, expires_at, attempts) VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), 0)");
    $saveToken->bind_param("is", $userId, $codeHash);
    $saveToken->execute();

    $body = "Hello {$name},\n\nYour PetPoint email verification code is: {$code}\n\nEnter this code on the signup verification screen within 10 minutes. You have up to 5 attempts. If you did not create this account, you can ignore this email.";
    return sendPetPointMail($email, 'Verify your PetPoint email', $body);
}

try {
    if (isset($_POST['signup'])) {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $rawPassword = $_POST['password'] ?? '';
        $role = 'USER';
        $googleCredential = trim($_POST['google_credential'] ?? '');

        if ($googleCredential !== '') {
            $postedCsrf = $_POST['google_signup_csrf'] ?? '';
            $sessionCsrf = $_SESSION['google_login_csrf'] ?? '';
            $clientId = getenv('PETPOINT_GOOGLE_CLIENT_ID') ?: '';
            if (!is_string($postedCsrf) || !is_string($sessionCsrf) || !hash_equals($sessionCsrf, $postedCsrf) || $clientId === '') {
                redirectWithError('signup', 'Google signup expired. Please select your Google account again.');
            }

            $googleClaims = googleVerifyIdToken($googleCredential, $clientId);
            if ($googleClaims === false || $email !== $googleClaims['email']) {
                redirectWithError('signup', 'Google could not verify this email. Please select your Google account again.');
            }
        }

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($rawPassword) < 8) {
            redirectWithError('signup', 'Enter a valid email, complete all fields, and use a password with at least 8 characters.');
        }

        if (!isset($_POST['terms_accepted'])) {
            redirectWithError('signup', 'You must accept the Terms and Privacy Policy to create an account.');
        }

        $password = password_hash($rawPassword, PASSWORD_DEFAULT);

        $checkEmail = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $checkEmail->bind_param("s", $email);
        $checkEmail->execute();
        $result = $checkEmail->get_result();

        if ($result->num_rows > 0) {
            if ($googleCredential !== '') {
                redirectWithError('login', 'This Google email is already registered. Please log in instead.');
            }
            redirectWithError('signup', 'Email is already registered!');
        }

        $insertUser = $conn->prepare("INSERT INTO users (name, email, password, role, email_verified) VALUES (?, ?, ?, ?, 0)");
        $insertUser->bind_param("ssss", $name, $email, $password, $role);
        $insertUser->execute();
        $userId = (int) $conn->insert_id;
        $_SESSION['pending_verification_email'] = $email;
        $_SESSION['pending_verification_name'] = $name;
        $emailSent = issueEmailVerification($conn, $userId, $name, $email);
        $_SESSION['verification_notice'] = $emailSent
            ? 'We sent a six-digit code to your email. Enter it below to finish signup.'
            : 'Your account was created, but the code could not be sent. Check SMTP settings and use Resend code below.';
        $_SESSION['verification_notice_type'] = $emailSent ? 'success' : 'error';
        header("Location: verify_email.php");
        exit();
    }

    if (isset($_POST['login'])) {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($email === '' || $password === '') {
            redirectWithError('login', 'Please enter your email and password.');
        }

        $email = strtolower($email);
        $stmt = $conn->prepare("SELECT id, name, email, password, role, email_verified FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                if (!(int) $user['email_verified']) {
                    redirectWithError('login', 'Your email is not verified yet. <a href="verify_email.php">Enter your signup code</a> before signing in.');
                }
                $role = strtoupper($user['role']);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['name'] = $user['name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $role;

                header($role === 'ADMIN' ? "Location: admin.php" : "Location: adopt.php");
                exit();
            }
        }

        redirectWithError('login', 'Incorrect email or password');
    }

    if (isset($_POST['request_password_reset'])) {
        $email = strtolower(trim($_POST['reset_email'] ?? ''));
        $genericMessage = 'If an account exists for that email, a password reset link has been sent.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            redirectWithError('reset', 'Enter a valid email address to request a password reset.');
        }

        $stmt = $conn->prepare("SELECT id, name FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $account = $stmt->get_result()->fetch_assoc();
        if ($account) {
            $token = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $invalidate = $conn->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
            $invalidate->bind_param("i", $account['id']);
            $invalidate->execute();
            $saveToken = $conn->prepare("INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 HOUR))");
            $saveToken->bind_param("is", $account['id'], $tokenHash);
            $saveToken->execute();

            $appUrl = rtrim(getenv('PETPOINT_APP_URL') ?: '', '/');
            $appPath = '';
            if ($appUrl === '') {
                $railwayDomain = getenv('RAILWAY_PUBLIC_DOMAIN') ?: '';
                if ($railwayDomain !== '') {
                    $appUrl = 'https://' . $railwayDomain;
                } else {
                    $forwardedProto = strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0]));
                    $scheme = $forwardedProto === 'https' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost');
                    $appUrl = $scheme . '://' . $host;
                    $directory = trim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
                    $appPath = $directory !== '' ? '/' . implode('/', array_map('rawurlencode', explode('/', $directory))) : '';
                }
            }
            $resetUrl = $appUrl . $appPath . '/reset_password.php?token=' . rawurlencode($token);
            $mailSent = sendPetPointMail($email, 'PetPoint password reset', "Hello {$account['name']},\n\nUse this link to reset your password within one hour:\n{$resetUrl}\n\nIf you did not request this, you can ignore this email.");

            if (!$mailSent) {
                $conn->query("UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = " . (int) $account['id'] . " AND used_at IS NULL");
            }
        }

        $_SESSION['reset_success'] = $genericMessage;
        $_SESSION['active_form'] = 'reset';
        header('Location: index.php');
        exit();
    }
} catch (mysqli_sql_exception $exception) {
    if (isset($_POST['request_password_reset'])) {
        redirectWithError('reset', 'We could not process your request. Please try again later.');
    }
    redirectWithError('login', 'Database connection error. Please make sure MySQL is running in XAMPP, then try again.');
}

header("Location: index.php");
exit();
?>
