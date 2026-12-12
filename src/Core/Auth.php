<?php

namespace App\Core;

use PDO;

final class Auth
{
    public static function user(): array
    {
        $token = Request::bearer();
        if (!$token) Response::error('Bearer token diperlukan.', 401);
        $q = Database::connection()->prepare('SELECT u.id,u.name,u.email,p.display_name,p.full_name,p.phone,p.photo_url,ut.id token_id FROM user_tokens ut JOIN users u ON u.id=ut.user_id LEFT JOIN profiles p ON p.user_id=u.id WHERE ut.token=? AND (ut.expires_at IS NULL OR ut.expires_at>NOW()) AND u.is_active=1 LIMIT 1');
        $q->execute([$token]);
        $user = $q->fetch();
        if (!$user) Response::error('Token tidak valid atau kedaluwarsa.', 401);
        Database::connection()->prepare('UPDATE user_tokens SET last_used_at=NOW() WHERE id=?')->execute([$user['token_id']]);
        $q = Database::connection()->prepare('SELECT r.slug FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?');
        $q->execute([$user['id']]);
        $user['roles'] = array_column($q->fetchAll(), 'slug');
        return $user;
    }
    public static function requirePartner(array $u): void
    {
        if (!in_array('partner', $u['roles'], true)) Response::error('Akses khusus mitra.', 403);
    }
    public static function requireApprovedPartner(array $u): void
    {
        self::requirePartner($u);
        $q = Database::connection()->prepare("SELECT status FROM partner_applications WHERE user_id=? LIMIT 1");
        $q->execute([$u['id']]);
        if ($q->fetchColumn() !== 'APPROVED') Response::error('Akun mitra belum disetujui admin.', 403);
    }
    public static function requireCustomer(array $u): void
    {
        if (!in_array('customer', $u['roles'], true)) Response::error('Akses khusus pelanggan.', 403);
    }
}
