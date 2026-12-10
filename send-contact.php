<?php

session_start();
require __DIR__ . '/support-contact.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function contactResponse(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['message' => $message], JSON_THROW_ON_ERROR);
    exit;
}

function contactField(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function reserveContactDelivery(int $now): bool
{
    $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'petpoint-contact-' . hash('sha256', __DIR__) . '.json';
    $file = @fopen($path, 'c+');
    if (!$file) {
        throw new RuntimeException('Contact rate limit storage unavailable.');
    }
    try {
        if (!flock($file, LOCK_EX)) {
            throw new RuntimeException('Could not lock contact rate limit storage.');
        }
        $sent = json_decode(stream_get_contents($file) ?: '[]', true) ?: [];
        $sent = array_values(array_filter($sent, static fn ($time) => is_int($time) && $time > $now - 600));
        if (count($sent) >= 40) {
            return false;
        }
        $sent[] = $now;
        $payload = json_encode($sent, JSON_THROW_ON_ERROR);
        rewind($file);
        if (!ftruncate($file, 0) || fwrite($file, $payload) !== strlen($payload) || !fflush($file)) {
            throw new RuntimeException('Could not record contact message attempt.');
        }
        return true;
    } finally {
        fclose($file);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    contactResponse(405, 'Use the Contact Us form to send a message.');
}
if (empty($_SESSION['contact_csrf']) || !hash_equals($_SESSION['contact_csrf'], contactField('csrf'))) {
    contactResponse(403, 'Your contact form has expired. Refresh the page and try again.');
}
if (contactField('website') !== '') {
    contactResponse(422, 'The message could not be submitted.');
}

$name = contactField('name');
$email = contactField('email');
$message = contactField('message');
if (!preg_match('/\A[^\p{Cc}]{1,100}\z/u', $name)
    || strlen($email) > 254 || preg_match('/[\r\n]/', $email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || !preg_match('/\A.{1,2000}\z/su', $message)) {
    contactResponse(422, 'Enter your name, a valid email address, and a message of up to 2,000 characters.');
}

$now = time();
if ($now - ($_SESSION['contact_last_attempt'] ?? 0) < 30) {
    contactResponse(429, 'Please wait 30 seconds before trying again.');
}
$_SESSION['contact_last_attempt'] = $now;
session_write_close();

try {
    if (!reserveContactDelivery($now)) {
        contactResponse(429, 'The contact form is busy. Please try again in a few minutes.');
    }
    $body = "Name: {$name}\nReply email: {$email}\n\n{$message}";
    if (sendPetPointMail($contactEmail, 'PetPoint contact form', $body, $email)) {
        contactResponse(200, 'Your message was sent to PetPoint.');
    }
} catch (Throwable $exception) {
    error_log('[PetPoint contact] Message delivery failed.');
}
contactResponse(503, 'Your message could not be sent. Try again later or email PetPoint directly.');
