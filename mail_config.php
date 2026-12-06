<?php
$smtpUsername = getenv('PETPOINT_SMTP_USERNAME') ?: '';
$smtpPassword = getenv('PETPOINT_SMTP_PASSWORD') ?: '';
$smtpFrom = getenv('PETPOINT_SMTP_FROM') ?: $smtpUsername;

return [
    'enabled' => $smtpUsername !== '' && $smtpPassword !== '' && $smtpFrom !== '',
    'host' => getenv('PETPOINT_SMTP_HOST') ?: 'smtp.gmail.com',
    'username' => $smtpUsername, 
    'password' => $smtpPassword,
    'port' => (int) (getenv('PETPOINT_SMTP_PORT') ?: 587),
    'secure' => getenv('PETPOINT_SMTP_SECURE') ?: 'tls',
    'from_email' => $smtpFrom,
    'from_name' => getenv('PETPOINT_SMTP_FROM_NAME') ?: 'PetPoint',
];
?>
