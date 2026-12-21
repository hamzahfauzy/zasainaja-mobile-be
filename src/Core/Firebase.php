<?php

namespace App\Core;

use RuntimeException;

class Firebase
{
    private string $credentials;
    private string $projectId;

    public function __construct()
    {
        $this->credentials = '/config/service-account.json';

        $config = json_decode(
            file_get_contents($this->credentials),
            true
        );

        if (!$config || empty($config['project_id'])) {
            throw new RuntimeException('Firebase credentials tidak valid.');
        }

        $this->projectId = $config['project_id'];
    }

    private function base64Url(string $data): string
    {
        return rtrim(
            strtr(base64_encode($data), '+/', '-_'),
            '='
        );
    }

    private function getAccessToken(): string
    {
        $config = json_decode(
            file_get_contents($this->credentials),
            true
        );

        $now = time();

        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT'
        ];

        $claims = [
            'iss' => $config['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600
        ];

        $jwt = $this->base64Url(json_encode($header))
            . '.'
            . $this->base64Url(json_encode($claims));

        openssl_sign(
            $jwt,
            $signature,
            $config['private_key'],
            OPENSSL_ALGO_SHA256
        );

        $jwt .= '.' . $this->base64Url($signature);

        $ch = curl_init(
            'https://oauth2.googleapis.com/token'
        );

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' =>
                    'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded'
            ]
        ]);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException($error);
        }

        curl_close($ch);

        $result = json_decode($response, true);

        if ($status !== 200 || empty($result['access_token'])) {
            throw new RuntimeException(
                'OAuth error: ' . $response
            );
        }

        return $result['access_token'];
    }

    public function send(
        string $deviceToken,
        string $title,
        string $body,
        array $data = []
    ): array {

        $accessToken = $this->getAccessToken();

        // FCM data values harus berupa string.
        $data = array_map(
            fn($value) => (string) $value,
            $data
        );

        $payload = [
            'message' => [
                'token' => $deviceToken,

                'notification' => [
                    'title' => $title,
                    'body' => $body
                ],

                'data' => $data,

                'android' => [
                    'priority' => 'HIGH',
                    'notification' => [
                        'channel_id' => 'general',
                        'sound' => 'default'
                    ]
                ]
            ]
        ];

        $url = sprintf(
            'https://fcm.googleapis.com/v1/projects/%s/messages:send',
            $this->projectId
        );

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json'
            ]
        ]);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($response === false) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException($error);
        }

        curl_close($ch);

        $result = json_decode($response, true);

        if ($status < 200 || $status >= 300) {
            return [
                'success' => false,
                'http_code' => $status,
                'error' => $result
            ];
        }

        return [
            'success' => true,
            'response' => $result
        ];
    }
}
