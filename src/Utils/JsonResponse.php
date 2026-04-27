<?php

declare(strict_types=1);

namespace App\Utils;

final class JsonResponse
{
    public static function ok(array $payload = [], int $status = 200): never
    {
        self::send($payload, $status);
    }

    public static function error(string $message, int $status = 400): never
    {
        self::send(['error' => $message], $status);
    }

    private static function send(array $payload, int $status): never
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
