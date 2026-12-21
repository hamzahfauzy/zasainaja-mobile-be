<?php

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

class FirebaseMessaging
{
    private PDO $db;
    private array $serviceAccount;
    private string $cacheFile;

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function __construct(PDO $db, ?string $serviceAccountPath = null)
    {
        $this->db = $db;

        $serviceAccountPath = $serviceAccountPath ?: __DIR__ . '/../../config/service-account.json';

        if (!file_exists($serviceAccountPath)) {
            throw new RuntimeException('Firebase Service Account tidak ditemukan.');
        }

        $content = file_get_contents($serviceAccountPath);
        $account = json_decode($content, true);

        if (
            !is_array($account) ||
            empty($account['project_id']) ||
            empty($account['client_email']) ||
            empty($account['private_key'])
        ) {
            throw new RuntimeException('Konfigurasi Firebase Service Account tidak valid.');
        }

        $this->serviceAccount = $account;

        $this->cacheFile = sys_get_temp_dir()
            . '/fcm_access_token_'
            . hash('sha256', $account['project_id'])
            . '.json';
    }

    /**
     * Mengirim notifikasi ke satu pengguna.
     *
     * $appType:
     * customer, partner, atau null untuk semua aplikasi.
     */
    public function sendToUser(
        int $userId,
        string $title,
        string $message,
        array $data = [],
        ?string $appType = null
    ): array {

        $sql = "
            SELECT id, token
            FROM device_tokens
            WHERE user_id = ?
              AND is_active = 1
        ";

        $params = [$userId];

        if ($appType !== null) {
            $sql .= " AND app_type = ?";
            $params[] = $appType;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $devices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [
            'total' => count($devices),
            'success' => 0,
            'failed' => 0,
            'invalid' => 0,
            'details' => []
        ];

        foreach ($devices as $device) {
            $result = $this->sendToToken(
                $device['token'],
                $title,
                $message,
                $data
            );

            if ($result['success']) {
                $results['success']++;
            } else {
                $results['failed']++;

                if ($result['invalid_token']) {
                    $this->deactivateToken((int) $device['id']);
                    $results['invalid']++;
                }
            }

            $results['details'][] = [
                'device_id' => (int) $device['id'],
                'success' => $result['success'],
                'error' => $result['error']
            ];
        }

        return $results;
    }

    /**
     * Mengirim notifikasi ke satu FCM Token.
     */
    public function sendToToken(
        string $token,
        string $title,
        string $message,
        array $data = []
    ): array {

        try {
            $accessToken = $this->getAccessToken();

            // FCM data values harus berupa string.
            $stringData = [];

            foreach ($data as $key => $value) {
                if (is_array($value) || is_object($value)) {
                    $stringData[$key] = json_encode($value);
                } elseif (is_bool($value)) {
                    $stringData[$key] = $value ? 'true' : 'false';
                } elseif ($value === null) {
                    $stringData[$key] = '';
                } else {
                    $stringData[$key] = (string) $value;
                }
            }

            $url = 'https://fcm.googleapis.com/v1/projects/'
                . rawurlencode($this->serviceAccount['project_id'])
                . '/messages:send';

            $payloadData = array_merge($data, [
                'title' => $title,
                'body' => $message
            ]);

            $message = [
                'token' => $token,
                'data' => array_map(
                    fn($value) => (string) $value,
                    $payloadData
                ),
                'android' => [
                    'priority' => 'HIGH'
                ]
            ];

            $payload = [
                'message' => $message
            ];

            $response = $this->httpPost(
                $url,
                $accessToken,
                $payload
            );

            // Jika access token ditolak, hapus cache dan coba sekali lagi.
            if ($response['status'] === 401) {
                $this->clearAccessTokenCache();

                $accessToken = $this->getAccessToken();

                $response = $this->httpPost(
                    $url,
                    $accessToken,
                    $payload
                );
            }

            $responseData = $response['data'];

            if (
                $response['status'] >= 200 &&
                $response['status'] < 300
            ) {
                return [
                    'success' => true,
                    'invalid_token' => false,
                    'error' => null,
                    'response' => $responseData
                ];
            }

            $errorCode = $responseData['error']['details'][0]['errorCode']
                ?? '';

            $errorStatus = $responseData['error']['status']
                ?? '';

            $invalidToken = in_array(
                $errorCode,
                ['UNREGISTERED'],
                true
            ) || $errorStatus === 'UNREGISTERED';

            return [
                'success' => false,
                'invalid_token' => $invalidToken,
                'error' => $responseData['error']['message']
                    ?? 'FCM request gagal.',
                'response' => $responseData
            ];

        } catch (Throwable $e) {
            error_log('FCM Error: ' . $e->getMessage());

            return [
                'success' => false,
                'invalid_token' => false,
                'error' => 'Gagal mengirim notifikasi.',
                'response' => null
            ];
        }
    }

    /**
     * Membuat atau mengambil OAuth Access Token.
     */
    private function getAccessToken(): string
    {
        if (file_exists($this->cacheFile)) {
            $cached = json_decode(
                file_get_contents($this->cacheFile),
                true
            );

            if (
                !empty($cached['access_token']) &&
                !empty($cached['expires_at']) &&
                $cached['expires_at'] > time() + 60
            ) {
                return $cached['access_token'];
            }
        }

        $now = time();

        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT'
        ];

        $claims = [
            'iss' => $this->serviceAccount['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600
        ];

        $base64Header = $this->base64UrlEncode(
            json_encode($header)
        );

        $base64Claims = $this->base64UrlEncode(
            json_encode($claims)
        );

        $unsignedJwt = $base64Header . '.' . $base64Claims;

        $privateKey = openssl_pkey_get_private(
            $this->serviceAccount['private_key']
        );

        if (!$privateKey) {
            throw new RuntimeException('Private key Firebase tidak valid.');
        }

        $signature = '';

        $signed = openssl_sign(
            $unsignedJwt,
            $signature,
            $privateKey,
            OPENSSL_ALGO_SHA256
        );

        openssl_free_key($privateKey);

        if (!$signed) {
            throw new RuntimeException('Gagal menandatangani JWT.');
        }

        $jwt = $unsignedJwt . '.' . $this->base64UrlEncode($signature);

        $ch = curl_init(self::TOKEN_URL);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt
            ]),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded'
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($response === false || $status !== 200) {
            throw new RuntimeException(
                'Gagal memperoleh Firebase Access Token: '
                . ($curlError ?: $response)
            );
        }

        $result = json_decode($response, true);

        if (empty($result['access_token'])) {
            throw new RuntimeException('Firebase Access Token tidak tersedia.');
        }

        $expiresIn = (int) ($result['expires_in'] ?? 3600);

        file_put_contents(
            $this->cacheFile,
            json_encode([
                'access_token' => $result['access_token'],
                'expires_at' => $now + $expiresIn
            ]),
            LOCK_EX
        );

        @chmod($this->cacheFile, 0600);

        return $result['access_token'];
    }

    /**
     * HTTP POST ke Firebase.
     */
    private function httpPost(
        string $url,
        string $accessToken,
        array $payload
    ): array {

        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json'
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException(
                'FCM cURL error: ' . $curlError
            );
        }

        return [
            'status' => $status,
            'data' => json_decode($response, true) ?: []
        ];
    }

    /**
     * Menonaktifkan token yang sudah tidak valid.
     */
    private function deactivateToken(int $deviceId): void
    {
        $stmt = $this->db->prepare("
            UPDATE device_tokens
            SET is_active = 0,
                updated_at = NOW()
            WHERE id = ?
        ");

        $stmt->execute([$deviceId]);
    }

    private function clearAccessTokenCache(): void
    {
        if (file_exists($this->cacheFile)) {
            unlink($this->cacheFile);
        }
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(
            strtr(base64_encode($data), '+/', '-_'),
            '='
        );
    }
}