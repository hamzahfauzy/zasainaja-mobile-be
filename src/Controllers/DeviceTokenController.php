<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Response;
use Throwable;

class DeviceTokenController extends ApiController
{
    public function register(array $u)
    {
        // User berasal dari middleware/authentication

        if (!$u) {
            return Response::error(
                'Unauthorized',
                401
            );
        }

        $userId = $u['id'];

        $input = $this->body();

        $token = trim($input['token'] ?? '');
        $appType = $input['app_type'] ?? 'customer';

        if ($token === '') {
            return Response::error(
                'FCM token wajib diisi',
                422,
            );
        }

        if (!in_array($appType, ['customer', 'partner'], true)) {
            return Response::error(
                'App type tidak valid',
                422,
            );
        }

        if (strlen($token) > 512) {
            return Response::error(
                'FCM token terlalu panjang',
                422,
            );
        }

        try {
            $db = $this->db;

            $sql = "
                INSERT INTO device_tokens (
                    user_id,
                    token,
                    app_type,
                    platform,
                    is_active,
                    last_used_at,
                    created_at,
                    updated_at
                ) VALUES (
                    :user_id,
                    :token,
                    :app_type,
                    'android',
                    1,
                    NOW(),
                    NOW(),
                    NOW()
                )
                ON DUPLICATE KEY UPDATE
                    user_id = VALUES(user_id),
                    app_type = VALUES(app_type),
                    platform = 'android',
                    is_active = 1,
                    last_used_at = NOW(),
                    updated_at = NOW()
            ";

            $stmt = $db->prepare($sql);

            $stmt->execute([
                'user_id' => $userId,
                'token' => $token,
                'app_type' => $appType
            ]);

            return Response::ok(
                [
                    'app_type' => $appType
                ],
                'FCM token berhasil disimpan',
            );

        } catch (Throwable $e) {

            error_log($e->getMessage());

            return Response::error(
                'Gagal menyimpan FCM token',
                500,
            );
        }
    }
}