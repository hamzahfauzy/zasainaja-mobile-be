<?php
namespace App\Controllers;

use App\Core\{Database, Response, Request};
use App\Services\GoogleAuthService;

final class AuthController extends ApiController
{
    public function register(): never
    {
        $step = "Memulai transaksi";
        $b = $this->body();
        $name = trim((string) ($b["name"] ?? ($b["full_name"] ?? "")));
        $address = trim((string) ($b["address"] ?? ""));
        $phone = preg_replace("/\s+/", "", trim((string) ($b["phone"] ?? "")));
        $password = (string) ($b["password"] ?? "");
        if (
            $name === "" ||
            $address === "" ||
            $phone === "" ||
            $password === ""
        ) {
            Response::error(
                "Nama lengkap, alamat, nomor WA, dan password wajib diisi.",
            );
        }
        if (!preg_match('/^[0-9+().-]{8,25}$/', $phone)) {
            Response::error("Format nomor WhatsApp tidak valid.");
        }
        if (strlen($password) < 8) {
            Response::error("Password minimal 8 karakter.");
        }
        $q = $this->db->prepare("SELECT id FROM profiles WHERE phone=?");
        $q->execute([$phone]);
        if ($q->fetchColumn()) {
            Response::error("Nomor WhatsApp sudah terdaftar.", 409);
        }
        $this->db->beginTransaction();
        try {
            $step = "Insert users";
            $q = $this->db->prepare(
                "INSERT INTO users(name,email,password,is_active) VALUES(?,?,?,1)",
            );
            $q->execute([$name, $phone.'@zasainaja.id', password_hash($password, PASSWORD_DEFAULT)]);
            $uid = (int) $this->db->lastInsertId();
            $step = "Insert profiles";
            $q = $this->db->prepare(
                "INSERT INTO profiles(user_id,display_name,full_name,phone,address,record_type) VALUES(?,?,?,?,?,'CUSTOMER')",
            );
            $q->execute([$uid, $name, $name, $phone, $address]);
            $step = "Get customer role";
            $q = $this->db->prepare(
                "SELECT id FROM roles WHERE slug='customer' LIMIT 1",
            );
            $q->execute();
            $role = (int) $q->fetchColumn();
            if (!$role) {
                throw new \RuntimeException(
                    "Role customer belum tersedia. Jalankan seeder role terlebih dahulu.",
                );
            }
            $step = "Insert user_roles";
            $this->db
                ->prepare("INSERT INTO user_roles(user_id,role_id) VALUES(?,?)")
                ->execute([$uid, $role]);

            $step = "Issue token";
            $token = $this->issueToken($uid, $b, "Customer App");

            $step = "Commit transaction";
            $this->db->commit();
            Response::ok(
                [
                    "token" => $token,
                    "token_type" => "Bearer",
                    "user" => [
                        "id" => $uid,
                        "name" => $name,
                        "phone" => $phone,
                        "address" => $address,
                    ],
                    "roles" => ["customer"],
                ],
                "Pendaftaran berhasil.",
                201,
            );
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if (
                $e instanceof \PDOException &&
                (string) $e->getCode() === "23000"
            ) {
                Response::error("Nomor WhatsApp sudah terdaftar. ", 409);
            }
            Response::error("Pendaftaran gagal. Kode {$step}: " . $e->getMessage(), 500);
        }
    }
    public function login(): never
    {
        $b = $this->body();
        $phone = trim((string) ($b["phone"] ?? ""));
        $password = (string) ($b["password"] ?? "");
        $app = (string) ($b["app"] ?? "");
        if ($phone === "" || $password === "") {
            Response::error("Nomor telepon dan password wajib diisi.");
        }
        if ($app === "" || !in_array($app, ['partner', 'customer'])) {
            Response::error("Nomor telepon dan password tidak valid.");
        }
        $q = $this->db->prepare(
            "SELECT u.id,u.name,u.email,u.password,u.is_active,p.display_name,p.full_name,p.phone,p.photo_url,p.address FROM users u JOIN profiles p ON p.user_id=u.id WHERE p.phone=? LIMIT 1",
        );
        $q->execute([$phone]);
        $u = $q->fetch();
        if (!$u || !password_verify($password, $u["password"])) {
            Response::error("Nomor telepon atau password salah.", 401);
        }
        if (!(int) $u["is_active"]) {
            Response::error("Akun dinonaktifkan.", 403);
        }
        $r = $this->db->prepare(
            "SELECT ro.slug FROM user_roles ur JOIN roles ro ON ro.id=ur.role_id WHERE ur.user_id=?",
        );
        $r->execute([$u["id"]]);

        // validate app role
        $roles = array_column($r->fetchAll(), "slug");
        if(!in_array($app, $roles, true))
        {
            Response::error(
                "Akun tidak memiliki role yang dapat digunakan.",
                403,
            );
        }
        
        if ($app == 'partner' && in_array("partner", $roles, true)) {
            $a = $this->db->prepare(
                "SELECT status,admin_notes FROM partner_applications WHERE user_id=?",
            );
            $a->execute([$u["id"]]);
            $app = $a->fetch();
            if (!$app || $app["status"] !== "APPROVED") {
                Response::error(
                    "Pendaftaran mitra belum disetujui admin.",
                    403,
                    ["application" => $app ?: ["status" => "NOT_SUBMITTED"]],
                );
            }
        }
        
        if (
            !in_array("partner", $roles, true) &&
            !in_array("customer", $roles, true)
        ) {
            Response::error(
                "Akun tidak memiliki role yang dapat digunakan.",
                403,
            );
        }
        $token = $this->issueToken((int) $u["id"], $b, "ZasainAja App");
        unset($u["password"], $u["is_active"]);
        $result = require dirname(__DIR__, 2) . "/config/app.php";
        Response::ok(
            [
                "token" => $token,
                "token_type" => "Bearer",
                "expires_in_days" => (int) $result["token_ttl_days"],
                "user" => $u,
                "roles" => $roles,
            ],
            "Login berhasil.",
        );
    }
    private function issueToken(
        int $uid,
        array $b,
        string $defaultDevice,
    ): string {
        $token = bin2hex(random_bytes(32));
        $ttl = require dirname(__DIR__, 2) . "/config/app.php";
        $ttl = (int) $ttl[
            "token_ttl_days"
        ];
        $q = $this->db->prepare(
            "INSERT INTO user_tokens(user_id,token,device_name,ip_address,user_agent,expires_at) VALUES(?,?,?,?,?,DATE_ADD(NOW(),INTERVAL ? DAY))",
        );
        $q->execute([
            $uid,
            $token,
            substr((string) ($b["device_name"] ?? $defaultDevice), 0, 100),
            Request::ip(),
            $_SERVER["HTTP_USER_AGENT"] ?? null,
            $ttl,
        ]);
        $this->db
            ->prepare("UPDATE users SET last_login_at=NOW() WHERE id=?")
            ->execute([$uid]);
        return $token;
    }
    public function me(array $u): never
    {
        Response::ok($u);
    }
    public function logout(array $u): never
    {
        $t = Request::bearer();
        $this->db
            ->prepare("DELETE FROM user_tokens WHERE token=? AND user_id=?")
            ->execute([$t, $u["id"]]);
        Response::ok([], "Logout berhasil.");
    }
    public function application(array $u): never
    {
        $q = $this->db->prepare(
            "SELECT id,business_name,business_description,status,admin_notes,submitted_at,reviewed_at FROM partner_applications WHERE user_id=?",
        );
        $q->execute([$u["id"]]);
        Response::ok(["application" => $q->fetch() ?: null]);
    }

    public function google(): void
    {
        try {
            // Ambil payload JSON.
            $input = $this->body();

            if (!is_array($input)) {
                Response::error(
                    'Format request tidak valid.',
                    400
                );
            }

            $credential = trim(
                (string) ($input['credential'] ?? '')
            );

            if ($credential === '') {
                Response::error(
                    'Google credential wajib diisi.',
                    422,
                );
            }

            // Inisialisasi service menggunakan koneksi controller.
            $service = new GoogleAuthService($this->db, $this);

            $result = $service->authenticate(
                idToken: $credential,
                deviceName: $input['device_name'] ?? null,
                ipAddress: $_SERVER['REMOTE_ADDR'] ?? null,
                userAgent: $_SERVER['HTTP_USER_AGENT'] ?? null
            );

            Response::ok(
                $result,
                'Login Google berhasil.',
            );

        } catch (\Throwable $e) {
            error_log(
                '[Google Login] ' . $e->getMessage()
            );

            $message = $e->getMessage();

            $statusCode = 500;

            if (
                str_contains($message, 'tidak valid') ||
                str_contains($message, 'kedaluwarsa') ||
                str_contains($message, 'tidak ditemukan') ||
                str_contains($message, 'tidak sesuai') ||
                str_contains($message, 'belum terverifikasi') ||
                str_contains($message, 'tidak boleh kosong')
            ) {
                $statusCode = 401;
            } elseif (
                str_contains($message, 'sudah terdaftar') ||
                str_contains($message, 'tidak aktif')
            ) {
                $statusCode = 403;
            } elseif (
                str_contains($message, 'Role default')
            ) {
                $statusCode = 500;
            }

            Response::error(
                $message,
                $statusCode
            );
        }
    }
}
