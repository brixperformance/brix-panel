<?php

declare(strict_types=1);

function user_activity_truncate($value, int $length): string
{
    $text = trim((string) $value);
    if ($text === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($text, 0, $length);
    }

    return substr($text, 0, $length);
}

function user_activity_client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value === '') {
            continue;
        }

        return trim(explode(',', $value)[0]);
    }

    return '';
}

function activity_traffic(mixed $value): string
{
    return in_array($value, ['human', 'bot', 'all'], true) ? $value : 'human';
}
