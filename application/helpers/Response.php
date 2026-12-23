<?php

declare(strict_types=1);

function send_text_response(string $message, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

function send_text_success(string $message = 'OK'): void
{
    send_text_response($message, 200);
}

function send_text_error(string $message, int $statusCode = 400): void
{
    send_text_response($message, $statusCode);
}

function send_json_response(array $payload, int $statusCode = 200, int $flags = 0): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, $flags);
    exit;
}

function send_json_error(string $message, int $statusCode = 400, array $extra = [], int $flags = 0): void
{
    send_json_response(array_merge($extra, ['error' => $message]), $statusCode, $flags);
}

// Keep regular POST redirects for clients that don't request JSON.
function panel_form_result(bool $saved, string $message): void
{
    if (($_SERVER['HTTP_ACCEPT'] ?? '') === 'application/json') {
        send_json_response(['ok' => $saved, 'message' => $message], $saved ? 200 : 422);
    }
}
