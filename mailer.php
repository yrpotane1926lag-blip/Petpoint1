<?php
function sendPetPointMail(string $to, string $subject, string $body, ?string $replyTo = null): bool
{
    $apiKey = trim(getenv('RESEND_API_KEY') ?: '');
    $from = trim(getenv('RESEND_FROM_EMAIL') ?: 'PetPoint <onboarding@resend.dev>');
    if ($apiKey === '') {
        error_log('[PetPoint mail] RESEND_API_KEY is missing.');
        return false;
    }

    $payload = [
        'from' => $from,
        'to' => [$to],
        'subject' => $subject,
        'text' => $body,
    ];
    if ($replyTo) {
        $payload['reply_to'] = $replyTo;
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Authorization: Bearer {$apiKey}\r\nContent-Type: application/json\r\nAccept: application/json\r\n",
            'content' => json_encode($payload, JSON_UNESCAPED_SLASHES),
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);
    $response = @file_get_contents('https://api.resend.com/emails', false, $context);
    $statusLine = $http_response_header[0] ?? '';
    preg_match('/\\s(\\d{3})\\s/', $statusLine, $statusMatch);
    $status = isset($statusMatch[1]) ? (int) $statusMatch[1] : 0;

    if ($response === false || $status < 200 || $status >= 300) {
        $errorData = is_string($response) ? json_decode($response, true) : null;
        $error = is_array($errorData) ? ($errorData['message'] ?? $errorData['name'] ?? 'API request failed') : 'API request failed';
        $error = str_replace([$apiKey, $to], '[redacted]', (string) $error);
        error_log('[PetPoint mail] Resend API request failed (HTTP ' . $status . '): ' . $error);
        return false;
    }

    return true;
}
?>
