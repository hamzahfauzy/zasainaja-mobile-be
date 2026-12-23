<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\GoogleToken;
use PDO;
use RuntimeException;
use Throwable;

final class GoogleAuthService
{
    private const PROVIDER = 'google';

    // Sesuaikan jika role default aplikasi berbeda.
    private const DEFAULT_ROLE = 'customer';

    public function __construct(
        private $db,
        private $controller
    ) {
    }

    
    public function authenticate(
        string $idToken,
        string $app = 'customer',
        ?string $deviceName = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): array {
        if (!in_array($app, ['customer', 'partner'], true)) {
            throw new RuntimeException('Aplikasi tidak valid.');
        }

        // 1. Verifikasi Google ID Token.
        $googleUser = GoogleToken::verify($idToken);

        $this->db->beginTransaction();

        try {
            // 2. Cari akun Google yang sudah terhubung.
            $stmt = $this->db->prepare("
                SELECT
                    u.id,
                    u.name,
                    u.email,
                    u.is_active,
                    p.display_name,
                    p.full_name,
                    p.phone,
                    p.photo_url,
                    p.address
                FROM user_social_accounts sa
                INNER JOIN users u ON u.id = sa.user_id
                INNER JOIN profiles p ON p.user_id = u.id
                WHERE sa.provider = ?
                AND sa.provider_user_id = ?
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                self::PROVIDER,
                $googleUser['sub'],
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            /*
            * =====================================================
            * JALUR LOGIN: USER SUDAH TERDAFTAR
            * =====================================================
            */
            if ($user) {
                if ((int) $user['is_active'] !== 1) {
                    throw new RuntimeException('Akun pengguna tidak aktif.');
                }

                // Ambil seluruh role pengguna.
                $stmt = $this->db->prepare("
                    SELECT r.slug
                    FROM user_roles ur
                    INNER JOIN roles r ON r.id = ur.role_id
                    WHERE ur.user_id = ?
                ");

                $stmt->execute([$user['id']]);

                $roles = $stmt->fetchAll(PDO::FETCH_COLUMN);

                // Validasi role aplikasi.
                if (!in_array($app, $roles, true)) {
                    throw new RuntimeException(
                        'Anda tidak memiliki akses ke aplikasi ini.'
                    );
                }

                // Validasi persetujuan aplikasi partner.
                if ($app === 'partner') {
                    $stmt = $this->db->prepare("
                        SELECT status
                        FROM partner_applications
                        WHERE user_id = ?
                        LIMIT 1
                    ");

                    $stmt->execute([$user['id']]);

                    $application = $stmt->fetch(PDO::FETCH_ASSOC);

                    if (
                        !$application ||
                        $application['status'] !== 'APPROVED'
                    ) {
                        throw new RuntimeException(
                            'Akun mitra belum disetujui.'
                        );
                    }
                }

                // Buat token mengikuti mekanisme login.
                $token = $this->controller->issueToken(
                    (int) $user['id'],
                    [
                        'device_name' => $deviceName ?? 'ZasainAja App',
                    ],
                    "ZasainAja App"
                );

                $config = require dirname(__DIR__, 2) . '/config/app.php';

                $this->db->commit();

                return [
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in_days' => (int) $config['token_ttl_days'],
                    'user' => [
                        'id' => (int) $user['id'],
                        'name' => $user['name'],
                        'email' => $user['email'],
                        'display_name' => $user['display_name'],
                        'full_name' => $user['full_name'],
                        'phone' => $user['phone'],
                        'photo_url' => $user['photo_url'],
                        'address' => $user['address'],
                    ],
                    'roles' => $roles,
                ];
            }

            /*
            * =====================================================
            * JALUR REGISTER: USER BELUM TERDAFTAR
            * =====================================================
            */

            // Google Register hanya membuat akun customer.
            if ($app !== 'customer') {
                throw new RuntimeException(
                    'Akun Google belum terdaftar. Silakan daftar melalui aplikasi customer terlebih dahulu.'
                );
            }

            // Ambil role customer.
            $stmt = $this->db->prepare("
                SELECT id
                FROM roles
                WHERE slug = 'customer'
                LIMIT 1
            ");

            $stmt->execute();

            $roleId = $stmt->fetchColumn();

            if (!$roleId) {
                throw new RuntimeException(
                    'Role customer belum tersedia.'
                );
            }

            $name = trim((string) ($googleUser['name'] ?? ''));

            if ($name === '') {
                $name = $googleUser['email'];
            }

            // Buat nomor HP internal yang unik.
            $phone = $this->generateGooglePhone();

            // Samakan format email dengan register biasa.
            $email = $phone . '@zasainaja.id';

            // Password acak karena autentikasi menggunakan Google.
            $password = password_hash(
                bin2hex(random_bytes(32)),
                PASSWORD_DEFAULT
            );

            // Buat user.
            $stmt = $this->db->prepare("
                INSERT INTO users (
                    name,
                    email,
                    password,
                    is_active
                ) VALUES (?, ?, ?, 1)
            ");

            $stmt->execute([
                $name,
                $email,
                $password,
            ]);

            $userId = (int) $this->db->lastInsertId();

            // Buat profile mengikuti register biasa.
            $stmt = $this->db->prepare("
                INSERT INTO profiles (
                    user_id,
                    display_name,
                    full_name,
                    phone,
                    address,
                    record_type
                ) VALUES (?, ?, ?, ?, ?, 'CUSTOMER')
            ");

            $stmt->execute([
                $userId,
                $name,
                $name,
                $phone,
                '-',
            ]);

            // Berikan role customer.
            $stmt = $this->db->prepare("
                INSERT INTO user_roles (
                    user_id,
                    role_id
                ) VALUES (?, ?)
            ");

            $stmt->execute([
                $userId,
                $roleId,
            ]);

            // Hubungkan akun Google.
            $stmt = $this->db->prepare("
                INSERT INTO user_social_accounts (
                    user_id,
                    provider,
                    provider_user_id,
                    email
                ) VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $userId,
                self::PROVIDER,
                $googleUser['sub'],
                $googleUser['email'],
            ]);

            // Buat token mengikuti mekanisme register.
            $token = $this->controller->issueToken(
                $userId,
                [
                    'device_name' => $deviceName ?? 'ZasainAja App',
                ],
                "ZasainAja App"
            );

            $this->db->commit();

            // Format respons sama dengan register().
            return [
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $userId,
                    'name' => $name,
                    'phone' => $phone,
                    'address' => '-',
                ],
                'roles' => ['customer'],
            ];

        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    private function generateGooglePhone(): string
    {
        do {
            $phone = '999' . random_int(1000000000, 9999999999);

            $q = $this->db->prepare(
                "SELECT id FROM profiles WHERE phone = ? LIMIT 1"
            );
            $q->execute([$phone]);
        } while ($q->fetch());

        return $phone;
    }

}