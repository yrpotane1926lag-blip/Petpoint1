<?php
session_start();
require_once 'config.php';
require_once 'mailer.php';

function resendSignupCode(mysqli $conn, string $email): bool
{
    $stmt = $conn->prepare("SELECT id, name, email, email_verified FROM users WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user || (int) $user['email_verified']) {
        return false;
    }

    $recent = $conn->prepare("SELECT id FROM email_verification_tokens WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND) ORDER BY id DESC LIMIT 1");
    $recent->bind_param("i", $user['id']);
    $recent->execute();
    if ($recent->get_result()->fetch_assoc()) {
        return false;
    }

    $invalidate = $conn->prepare("UPDATE email_verification_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
    $invalidate->bind_param("i", $user['id']);
    $invalidate->execute();

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $save = $conn->prepare("INSERT INTO email_verification_tokens (user_id, token_hash, expires_at, attempts) VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE), 0)");
    $save->bind_param("is", $user['id'], $codeHash);
    $save->execute();

    $body = "Hello {$user['name']},\n\nYour PetPoint email verification code is: {$code}\n\nEnter this code on the signup verification screen within 10 minutes. You have up to 5 attempts. If you did not create this account, you can ignore this email.";
    return sendPetPointMail($email, 'Your PetPoint verification code', $body);
}

$email = (string) ($_SESSION['pending_verification_email'] ?? '');
$notice = $_SESSION['verification_notice'] ?? '';
$noticeType = $_SESSION['verification_notice_type'] ?? 'info';
unset($_SESSION['verification_notice']);
$messageType = 'error';
$noticeType = in_array($noticeType, ['success', 'error'], true) ? $noticeType : 'info';
unset($_SESSION['verification_notice_type']);
$message = '';
$success = false;

if ($email === '') {
    $message = 'Start by signing up with your email address.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_code'])) {
    if (resendSignupCode($conn, $email)) {
        $message = 'A new verification code was sent. It expires in 10 minutes.';
        $messageType = 'success';
    } else {
        $message = 'A code was sent recently, the email is already verified, or email delivery is unavailable. Wait a minute or check your SMTP settings.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_code'])) {
    $code = trim((string) ($_POST['code'] ?? ''));
    if (!preg_match('/^\d{6}$/', $code)) {
        $message = 'Enter the six-digit code from your email.';
    } else {
        $findUser = $conn->prepare("SELECT id, name, email, email_verified FROM users WHERE email = ? LIMIT 1");
        $findUser->bind_param("s", $email);
        $findUser->execute();
        $user = $findUser->get_result()->fetch_assoc();

        if (!$user) {
            $message = 'This signup could not be found. Please sign up again.';
        } elseif ((int) $user['email_verified']) {
            $success = true;
            $messageType = 'success';
            $message = 'Your email is already verified. You can sign in.';
        } else {
            $findCode = $conn->prepare("SELECT id, token_hash, attempts FROM email_verification_tokens WHERE user_id = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() ORDER BY id DESC LIMIT 1");
            $findCode->bind_param("i", $user['id']);
            $findCode->execute();
            $verification = $findCode->get_result()->fetch_assoc();

            if (!$verification) {
                $message = 'The code expired or is no longer active. Request a new code.';
            } elseif ((int) $verification['attempts'] >= 5) {
                $message = 'Too many incorrect attempts. Request a new code.';
            } elseif (!password_verify($code, $verification['token_hash'])) {
                $tokenId = (int) $verification['id'];
                $increment = $conn->prepare("UPDATE email_verification_tokens SET attempts = attempts + 1, used_at = IF(attempts + 1 >= 5, NOW(), used_at) WHERE id = ?");
                $increment->bind_param("i", $tokenId);
                $increment->execute();
                $message = (int) $verification['attempts'] >= 4
                    ? 'Too many incorrect attempts. Request a new code.'
                    : 'That code does not match. Check your email and try again.';
            } else {
                $conn->begin_transaction();
                try {
                    $verifyUser = $conn->prepare("UPDATE users SET email_verified = 1 WHERE id = ?");
                    $verifyUser->bind_param("i", $user['id']);
                    $verifyUser->execute();
                    $useCodes = $conn->prepare("UPDATE email_verification_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
                    $useCodes->bind_param("i", $user['id']);
                    $useCodes->execute();
                    $conn->commit();
                    unset($_SESSION['pending_verification_email'], $_SESSION['pending_verification_name']);
                    $_SESSION['login_success'] = 'Email confirmed. You can now sign in.';
                    $_SESSION['active_form'] = 'login';
                    header('Location: index.php');
                    exit();
                } catch (Throwable $exception) {
                    $conn->rollback();
                    $message = 'We could not confirm the code. Please try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PetPoint | Confirm Email</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="reset-page">
    <main class="reset-panel">
        <p><strong><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</strong></p>
        <h1>Confirm your email</h1>
        <?php if ($email !== ''): ?><p>Enter the six-digit code sent to <strong><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></strong>.</p><?php endif; ?>
        <?php if ($notice !== ''): ?><p class="reset-message <?= htmlspecialchars($noticeType, ENT_QUOTES, 'UTF-8') ?>" role="status"><?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if ($message !== ''): ?><p class="reset-message <?= htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8') ?>" role="<?= $messageType === 'success' ? 'status' : 'alert' ?>"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if ($email !== '' && !$success): ?>
            <form method="post" class="reset-form">
                <label for="verificationCode">Verification code</label>
                <input id="verificationCode" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required>
                <button type="submit" name="verify_code">Confirm email</button>
            </form>
            <form method="post" class="reset-form resend-code-form">
                <button type="submit" name="resend_code">Resend code</button>
            </form>
        <?php endif; ?>
        <a href="index.php">Return to PetPoint</a>
    </main>
</body>
</html>
