<?php

namespace App\Core;

final class Response
{
    public static function json(int $httpCode, int $status, string $message, array $data = []): never
    {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => $status, 'message' => $message, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    public static function ok(array $data = [], string $message = 'OK', int $http = 200): never
    {
        self::json($http, 1, $message, $data);
    }
    public static function error(string $message, int $http = 400, array $data = []): never
    {
        self::json($http, 0, $message, $data);
    }
}
