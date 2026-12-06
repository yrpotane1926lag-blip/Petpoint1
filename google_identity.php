<?php
function googleBase64UrlDecode(string $value): string|false
{
    $padding = strlen($value) % 4;
    if ($padding !== 0) {
        $value .= str_repeat('=', 4 - $padding);
    }
    return base64_decode(strtr($value, '-_', '+/'), true);
}

function googleDerEncode(int $tag, string $value): string
{
    $length = strlen($value);
    if ($length < 0x80) {
        $encodedLength = chr($length);
    } else {
        $lengthBytes = '';
        while ($length > 0) {
            $lengthBytes = chr($length & 0xff) . $lengthBytes;
            $length >>= 8;
        }
        $encodedLength = chr(0x80 | strlen($lengthBytes)) . $lengthBytes;
    }

    return chr($tag) . $encodedLength . $value;
}

function googleRsaKeyToPem(string $modulus, string $exponent): string|false
{
    $modulusBytes = googleBase64UrlDecode($modulus);
    $exponentBytes = googleBase64UrlDecode($exponent);
    if ($modulusBytes === false || $exponentBytes === false || $modulusBytes === '' || $exponentBytes === '') {
        return false;
    }

    $modulusBytes = ltrim($modulusBytes, "\x00");
    $exponentBytes = ltrim($exponentBytes, "\x00");
    if ($modulusBytes === '') $modulusBytes = "\x00";
    if ($exponentBytes === '') $exponentBytes = "\x00";
    if ((ord($modulusBytes[0]) & 0x80) !== 0) $modulusBytes = "\x00" . $modulusBytes;
    if ((ord($exponentBytes[0]) & 0x80) !== 0) $exponentBytes = "\x00" . $exponentBytes;

    $rsaKey = googleDerEncode(0x30, googleDerEncode(0x02, $modulusBytes) . googleDerEncode(0x02, $exponentBytes));
    $algorithm = hex2bin('300d06092a864886f70d0101010500');
    $subjectPublicKeyInfo = googleDerEncode(0x30, $algorithm . googleDerEncode(0x03, "\x00" . $rsaKey));

    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function googleVerifyIdToken(string $credential, string $clientId): array|false
{
    $parts = explode('.', $credential);
    if (count($parts) !== 3) return false;

    $headerJson = googleBase64UrlDecode($parts[0]);
    $claimsJson = googleBase64UrlDecode($parts[1]);
    $signature = googleBase64UrlDecode($parts[2]);
    $header = $headerJson !== false ? json_decode($headerJson, true) : null;
    $claims = $claimsJson !== false ? json_decode($claimsJson, true) : null;
    if (!is_array($header) || !is_array($claims) || $signature === false || ($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
        return false;
    }

    $context = stream_context_create(['http' => ['timeout' => 8], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $response = @file_get_contents('https://www.googleapis.com/oauth2/v3/certs', false, $context);
    $certData = is_string($response) ? json_decode($response, true) : null;
    $publicKey = false;
    foreach (($certData['keys'] ?? []) as $key) {
        if (($key['kid'] ?? '') === $header['kid'] && ($key['kty'] ?? '') === 'RSA' && ($key['alg'] ?? 'RS256') === 'RS256' && !empty($key['n']) && !empty($key['e'])) {
            $pem = googleRsaKeyToPem($key['n'], $key['e']);
            $publicKey = $pem !== false ? openssl_pkey_get_public($pem) : false;
            break;
        }
    }

    $signatureValid = $publicKey && openssl_verify($parts[0] . '.' . $parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    $email = strtolower(trim((string) ($claims['email'] ?? '')));
    $emailVerified = ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true';
    $timeValid = (int) ($claims['exp'] ?? 0) > time()
        && (int) ($claims['iat'] ?? 0) <= time() + 60
        && (!isset($claims['nbf']) || (int) $claims['nbf'] <= time());
    $valid = $signatureValid
        && in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)
        && ($claims['aud'] ?? '') === $clientId
        && $timeValid
        && $emailVerified
        && !empty($claims['sub'])
        && filter_var($email, FILTER_VALIDATE_EMAIL);

    if (!$valid) return false;
    $claims['email'] = $email;
    return $claims;
}
