<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class GoogleToken
{
    private const TOKEN_INFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

    public static function verify(string $idToken): array
    {
        if (trim($idToken) === '') {
            throw new RuntimeException('Google ID Token tidak boleh kosong.');
        }

        $clientId = trim((string) getenv('GOOGLE_CLIENT_ID'));

        if ($clientId === '') {
            throw new RuntimeException('Google Client ID belum dikonfigurasi.');
        }

        $ch = curl_init(self::TOKEN_INFO_URL);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'id_token' => $idToken,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException(
                'Gagal menghubungi Google: ' . $curlError
            );
        }

        $payload = json_decode($response, true);

        if ($httpCode !== 200 || !is_array($payload)) {
            throw new RuntimeException(
                'Google ID Token tidak valid.'
            );
        }

        // Pastikan token ditujukan untuk aplikasi kita.
        if (($payload['aud'] ?? '') !== $clientId) {
            throw new RuntimeException(
                'Google Client ID tidak sesuai.'
            );
        }

        // Validasi issuer.
        if (!in_array(
            $payload['iss'] ?? '',
            ['accounts.google.com', 'https://accounts.google.com'],
            true
        )) {
            throw new RuntimeException('Google Token issuer tidak valid.');
        }

        // Validasi masa berlaku.
        if ((int) ($payload['exp'] ?? 0) <= time()) {
            throw new RuntimeException('Google ID Token sudah kedaluwarsa.');
        }

        // Identitas Google wajib tersedia.
        if (empty($payload['sub'])) {
            throw new RuntimeException('Google User ID tidak ditemukan.');
        }

        if (empty($payload['email'])) {
            throw new RuntimeException('Email Google tidak ditemukan.');
        }

        if (($payload['email_verified'] ?? 'false') !== 'true'
            && ($payload['email_verified'] ?? false) !== true) {
            throw new RuntimeException('Email Google belum terverifikasi.');
        }

        return [
            'sub' => $payload['sub'],
            'email' => $payload['email'],
            'name' => $payload['name'] ?? '',
            'picture' => $payload['picture'] ?? null,
            'email_verified' => true,
        ];
    }
}
