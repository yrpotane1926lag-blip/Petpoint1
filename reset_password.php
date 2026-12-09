<?php
session_start();
require_once 'config.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$message = '';
$success = false;
$tokenHash = is_string($token) ? hash('sha256', $token) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (strlen($password) < 8) {
        $message = 'Use a password with at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $message = 'The passwords do not match.';
    } else {
        $stmt = $conn->prepare("SELECT id, user_id FROM password_reset_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() LIMIT 1");
        $stmt->bind_param("s", $tokenHash);
        $stmt->execute();
        $reset = $stmt->get_result()->fetch_assoc();

        if (!$reset) {
            $message = 'This reset link is invalid or expired. Request a new one.';
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $updateUser = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
            $updateUser->bind_param("si", $passwordHash, $reset['user_id']);
            $updateUser->execute();
            $useToken = $conn->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL");
            $useToken->bind_param("i", $reset['user_id']);
            $useToken->execute();
            $message = 'Your password has been reset. You can now sign in.';
            $success = true;
        }
    }
} else {
    $stmt = $conn->prepare("SELECT id FROM password_reset_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > UTC_TIMESTAMP() LIMIT 1");
    $stmt->bind_param("s", $tokenHash);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_assoc()) {
        $message = 'This reset link is invalid or expired. Request a new one.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PetPoint | Reset Password</title>
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="reset-page">
    <main class="reset-panel">
        <p><strong><span aria-hidden="true">&#128062;</span>&nbsp;PetPoint</strong></p>
        <h1>Reset your password</h1>
        <?php if ($message): ?><p class="reset-message <?= $success ? 'success' : '' ?>"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
        <?php if (!$success && $_SERVER['REQUEST_METHOD'] === 'GET' && $message === ''): ?>
            <form method="post" class="reset-form">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <label for="newPassword">New password</label><input id="newPassword" type="password" name="password" minlength="8" autocomplete="new-password" required>
                <label for="confirmPassword">Confirm new password</label><input id="confirmPassword" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                <button type="submit">Save new password</button>
            </form>
        <?php endif; ?>
        <a href="index.php">Return to PetPoint login</a>
    </main>
</body>
</html>
