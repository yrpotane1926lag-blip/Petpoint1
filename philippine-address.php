<?php

function philippineAddressFields(): array
{
    return [
        'street' => ['House or unit number and street', 'address-line1', true],
        'subdivision' => ['Subdivision, village, or sitio (optional)', 'address-line2', false],
        'barangay' => ['Barangay', 'address-level3', true],
        'city' => ['City or municipality', 'address-level2', true],
        'province' => ['Province or Metro Manila', 'address-level1', true],
        'postal_code' => ['ZIP code (optional)', 'postal-code', false],
    ];
}

function philippineAddressValues(mixed $input): array
{
    $values = [];
    foreach (philippineAddressFields() as $key => $_) {
        $value = is_array($input) ? ($input[$key] ?? '') : '';
        $values[$key] = is_string($value) ? trim($value) : '';
    }
    return $values;
}

function readPhilippineAddress(mixed $input, bool $required): ?array
{
    $values = philippineAddressValues($input);
    if (!$required && !array_filter($values, static fn ($value) => $value !== '')) {
        return [];
    }
    foreach (philippineAddressFields() as $key => [, , $needed]) {
        if (($needed && $values[$key] === '') || !preg_match('/\A[^\p{Cc}]{0,100}\z/u', $values[$key])) {
            return null;
        }
    }
    $postalCode = $values['postal_code'];
    if ($postalCode !== '' && !preg_match('/\A(?:[0-9]{4}|[A-Z0-9]{7})\z/i', $postalCode)) {
        return null;
    }
    $values['postal_code'] = strtoupper($postalCode);
    return $values;
}

function formatPhilippineAddress(array $parts): string
{
    $metro = strcasecmp($parts['province'], 'Metro Manila') === 0;
    $cityProvince = $metro
        ? trim($parts['postal_code'] . ' ' . $parts['city']) . ', ' . $parts['province']
        : $parts['city'] . ', ' . trim($parts['postal_code'] . ' ' . $parts['province']);
    return implode(', ', array_filter(
        [$parts['street'], $parts['subdivision'], $parts['barangay'], $cityProvince],
        static fn ($value) => $value !== ''
    ));
}
