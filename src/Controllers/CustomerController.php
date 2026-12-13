<?php

namespace App\Controllers;

use App\Core\Response;

final class CustomerController extends ApiController
{
    public function dashboard(array $u): never
    {
        $q = $this->db->prepare("SELECT COUNT(*) FROM tasks WHERE customer_id=? AND status IN ('ACCEPTED','IN_PROGRESS','WAITING_CUSTOMER_CONFIRMATION')");
        $q->execute([$u['id']]);
        $active = (int)$q->fetchColumn();
        $q = $this->db->prepare("SELECT COUNT(*) FROM tasks WHERE customer_id=? AND status='COMPLETED'");
        $q->execute([$u['id']]);
        $done = (int)$q->fetchColumn();
        Response::ok(['active_tasks' => $active, 'completed_tasks' => $done, 'summary' => ['active_jobs' => $active, 'completed_jobs' => $done]]);
    }
    public function partners(array $u): never
    {
        $service = (int)($_GET['service_id'] ?? 0);
        if ($service < 1) Response::error('service_id wajib diisi.');
        $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
        $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;
        $distance = ($lat !== null && $lng !== null) ? ', (6371 * ACOS(LEAST(1,GREATEST(-1,COS(RADIANS(?))*COS(RADIANS(p.lat))*COS(RADIANS(p.lng)-RADIANS(?))+SIN(RADIANS(?))*SIN(RADIANS(p.lat)))))) AS distance_km' : ', NULL AS distance_km, NULL AS distance';
        $sql = "SELECT u.id,u.id partner_id,u.name,u.name partner_name,UPPER(LEFT(COALESCE(p.display_name,u.name),2)) avatar,p.display_name,p.full_name,p.phone,p.address,p.photo_url,p.lat,p.lng,s.id partner_service_id,s.category_id service_id,s.name service_name,s.description service_description,s.description description,CASE WHEN s.price IS NULL THEN 'Harga dapat dinegosiasikan' WHEN s.price_type='STARTING_FROM' THEN CONCAT('Mulai Rp ',REPLACE(FORMAT(s.price,0),',','.')) ELSE CONCAT('Rp ',REPLACE(FORMAT(s.price,0),',','.')) END price,s.price_type,COALESCE(rv.rating,0) rating,COALESCE(rv.total_reviews,0) total_reviews,COALESCE(rv.total_reviews,0) reviews,1 verified{$distance} FROM partner_services s JOIN users u ON u.id=s.partner_id JOIN profiles p ON p.user_id=u.id JOIN partner_applications a ON a.user_id=u.id AND a.status='APPROVED' LEFT JOIN (SELECT partner_id,ROUND(AVG(rating),2) rating,COUNT(*) total_reviews FROM reviews GROUP BY partner_id) rv ON rv.partner_id=u.id WHERE s.category_id=? AND s.status='ACTIVE' AND u.is_active=1";
        $args = [];
        if ($lat !== null && $lng !== null) {
            $args[] = $lat;
            $args[] = $lng;
            $args[] = $lat;
        }
        $args[] = $service;
        $sql .= $lat !== null && $lng !== null ? ' ORDER BY distance_km ASC,s.created_at DESC' : ' ORDER BY rating DESC,s.created_at DESC';
        $sql .= ' LIMIT ' . min(100, max(1, (int)($_GET['limit'] ?? 30)));
        $q = $this->db->prepare($sql);
        $q->execute($args);
        $items = $q->fetchAll();
        foreach ($items as &$item) {
            $item['distance'] = $item['distance_km'] !== null ? round((float)$item['distance_km'], 1) : null;
        }
        unset($item);
        Response::ok($items);
    }
    public function partnerPortfolios(array $u, array $p): never
    {
        $service = (int)($_GET['service_id'] ?? 0);
        if ($service < 1) Response::error('service_id wajib diisi.');
        $check = $this->db->prepare("SELECT id FROM partner_services WHERE partner_id=? AND category_id=? AND status='ACTIVE'");
        $check->execute([$p['id'], $service]);
        if (!$check->fetchColumn()) Response::error('Mitra tidak memiliki layanan aktif pada kategori tersebut.', 404);
        $q = $this->db->prepare("SELECT po.id,po.partner_id,po.partner_service_id,po.title,po.description,po.created_at,ps.name service_name,(SELECT image_url FROM portfolio_images pi WHERE pi.portfolio_id=po.id ORDER BY pi.sort_order,pi.id LIMIT 1) image_url FROM portfolios po JOIN partner_services ps ON ps.id=po.partner_service_id WHERE po.partner_id=? AND ps.category_id=? AND ps.status='ACTIVE' ORDER BY po.created_at DESC");
        $q->execute([$p['id'], $service]);
        $items = $q->fetchAll();
        $images = $this->db->prepare('SELECT id,image_url,sort_order FROM portfolio_images WHERE portfolio_id=? ORDER BY sort_order,id');
        foreach ($items as &$item) {
            $images->execute([$item['id']]);
            $item['images'] = $images->fetchAll();
        }
        unset($item);

        $lat = isset($_GET['lat']) && is_numeric($_GET['lat']) ? (float)$_GET['lat'] : null;
        $lng = isset($_GET['lng']) && is_numeric($_GET['lng']) ? (float)$_GET['lng'] : null;
        $distance = ($lat !== null && $lng !== null) ? ', (6371 * ACOS(LEAST(1,GREATEST(-1,COS(RADIANS(?))*COS(RADIANS(p.lat))*COS(RADIANS(p.lng)-RADIANS(?))+SIN(RADIANS(?))*SIN(RADIANS(p.lat)))))) AS distance_km' : ', NULL AS distance_km, NULL AS distance';
        $sql = "SELECT u.id,u.id partner_id,u.name,u.name partner_name,UPPER(LEFT(COALESCE(p.display_name,u.name),2)) avatar,p.display_name,p.full_name,p.phone,p.address,p.photo_url,p.lat,p.lng,s.id partner_service_id,s.category_id service_id,s.name service_name,s.description service_description,s.description description,CASE WHEN s.price IS NULL THEN 'Harga dapat dinegosiasikan' WHEN s.price_type='STARTING_FROM' THEN CONCAT('Mulai Rp ',REPLACE(FORMAT(s.price,0),',','.')) ELSE CONCAT('Rp ',REPLACE(FORMAT(s.price,0),',','.')) END price,s.price_type,COALESCE(rv.rating,0) rating,COALESCE(rv.total_reviews,0) total_reviews,COALESCE(rv.total_reviews,0) reviews,1 verified{$distance} FROM partner_services s JOIN users u ON u.id=s.partner_id JOIN profiles p ON p.user_id=u.id JOIN partner_applications a ON a.user_id=u.id AND a.status='APPROVED' LEFT JOIN (SELECT partner_id,ROUND(AVG(rating),2) rating,COUNT(*) total_reviews FROM reviews GROUP BY partner_id) rv ON rv.partner_id=u.id WHERE u.id=? AND s.category_id=? AND s.status='ACTIVE' AND u.is_active=1";
        $args = [];
        if ($lat !== null && $lng !== null) {
            $args[] = $lat;
            $args[] = $lng;
            $args[] = $lat;
        }
        $args[] = $p['id'];
        $args[] = $service;
        $sql .= $lat !== null && $lng !== null ? ' ORDER BY distance_km ASC,s.created_at DESC' : ' ORDER BY rating DESC,s.created_at DESC';
        $profile = $this->db->prepare($sql);
        $profile->execute($args);

        // $profile = $this->db->prepare('SELECT u.id partner_id,u.name,p.display_name,p.full_name,p.phone,p.address,p.photo_url FROM users u JOIN profiles p ON p.user_id=u.id WHERE u.id=?');
        // $profile->execute([$p['id']]);

        $partner = $profile->fetch();
        $check = $this->db->prepare("SELECT * FROM partner_services WHERE partner_id=? AND category_id=? AND status='ACTIVE'");
        $check->execute([$p['id'], $service]);
        $partner['distance'] = $partner['distance_km'] !== null ? round((float)$partner['distance_km'], 1) : null;
        $partner['service'] = $check->fetch();
        
        Response::ok(['partner' => $partner, 'items' => $items]);
    }
    public function profile(array $u): never
    {
        $q = $this->db->prepare('SELECT u.id,u.name,p.display_name,p.full_name,p.phone,p.address,p.photo_url FROM users u JOIN profiles p ON p.user_id=u.id WHERE u.id=?');
        $q->execute([$u['id']]);
        $profile = $q->fetch();
        if (!$profile) Response::error('Profil tidak ditemukan.', 404);
        Response::ok($profile);
    }
    public function updateProfile(array $u): never
    {
        $b = $this->body();
        $allowed = ['name', 'address'];
        $this->db->beginTransaction();
        try {
            if (isset($b['name']) && trim($b['name']) !== '') {
                $name = trim($b['name']);
                $this->db->prepare('UPDATE users SET name=? WHERE id=?')->execute([$name, $u['id']]);
                $this->db->prepare('UPDATE profiles SET display_name=?,full_name=? WHERE user_id=?')->execute([$name, $name, $u['id']]);
            }
            if (array_key_exists('address', $b)) $this->db->prepare('UPDATE profiles SET address=? WHERE user_id=?')->execute([trim((string)$b['address']), $u['id']]);
            $this->db->commit();
            Response::ok([], 'Profil diperbarui.');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            Response::error('Gagal memperbarui profil.', 500);
        }
    }
    public function reviews(array $u): never
    {
        $q = $this->db->prepare('SELECT r.*,t.task_code,t.title task_title,p.name partner_name FROM reviews r JOIN tasks t ON t.id=r.task_id JOIN users p ON p.id=r.partner_id WHERE r.customer_id=? ORDER BY r.created_at DESC');
        $q->execute([$u['id']]);
        Response::ok($q->fetchAll());
    }
}
