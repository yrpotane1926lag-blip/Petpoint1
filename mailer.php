<?php
function sendPetPointMail(string $to, string $subject, string $body, ?string $replyTo = null): bool
{
    $configPath = __DIR__ . DIRECTORY_SEPARATOR . 'mail_config.php';
    $config = file_exists($configPath) ? require $configPath : [];
    $autoload = __DIR__ . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

    if (empty($config['enabled'])) {
        error_log('[PetPoint mail] SMTP is disabled or required SMTP environment variables are missing.');
        return false;
    }

    if (!file_exists($autoload)) {
        error_log('[PetPoint mail] Composer autoloader is missing; PHPMailer dependencies were not installed.');
        return false;
    }

    require_once $autoload;
    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        error_log('[PetPoint mail] PHPMailer class is unavailable after loading Composer dependencies.');
        return false;
    }

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Timeout = 8;
        $mail->Timelimit = 12;
        $mail->Host = $config['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $config['username'];
        $mail->Password = $config['password'];
        $mail->SMTPSecure = $config['secure'];
        $mail->Port = (int) $config['port'];
        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($to);
        if ($replyTo) {
            $mail->addReplyTo($replyTo);
        }
        $mail->Subject = $subject;
        $mail->Body = $body;
        return $mail->send();
    } catch (Throwable $exception) {
        $sensitiveValues = array_filter([
            $config['username'] ?? '',
            $config['password'] ?? '',
            $config['from_email'] ?? '',
            $to,
        ], static fn ($value) => is_string($value) && $value !== '');
        $errorMessage = str_replace($sensitiveValues, '[redacted]', $exception->getMessage());
        error_log('[PetPoint mail] SMTP delivery failed (' . get_class($exception) . '): ' . $errorMessage);
        return false;
    }
}
?>
