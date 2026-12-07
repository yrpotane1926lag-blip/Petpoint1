<?php

function normalizePhilippineMobile(string $value): ?string
{
    $number = str_replace([' ', '-'], '', trim($value));
    if (preg_match('/\A(?:0|\+63)?(9[0-9]{9})\z/', $number, $matches) !== 1) {
        return null;
    }

    return '+63' . $matches[1];
}
