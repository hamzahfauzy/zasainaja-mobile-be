<?php

namespace App\Controllers;

use App\Core\{Response, Upload};

final class PartnerController extends ApiController
{
    public function dashboard(array $u): never
    {
        $id = $u['id'];
        $q = $this->db->prepare("SELECT COUNT(*) FROM partner_services WHERE partner_id=? AND status='ACTIVE'");
        $q->execute([$id]);
        $services = (int)$q->fetchColumn();
        $q = $this->db->prepare("SELECT COUNT(*) FROM tasks WHERE partner_id=? AND status IN ('ACCEPTED','IN_PROGRESS','WAITING_CUSTOMER_CONFIRMATION')");
        $q->execute([$id]);
        $active = (int)$q->fetchColumn();
        $q = $this->db->prepare("SELECT COUNT(*) FROM tasks WHERE partner_id=? AND status='COMPLETED'");
        $q->execute([$id]);
        $completed = (int)$q->fetchColumn();
        $q = $this->db->prepare('SELECT COALESCE(ROUND(AVG(rating),2),0) rating,COUNT(*) total_reviews FROM reviews WHERE partner_id=?');
        $q->execute([$id]);
        $rating = $q->fetch();
        $q = $this->db->prepare("SELECT COUNT(*) FROM tasks WHERE partner_id=? AND status='PENDING_CUSTOMER'");
        $q->execute([$id]);
        $pending = (int)$q->fetchColumn();
        Response::ok(['summary' => ['active_services' => $services, 'active_jobs' => $active, 'completed_jobs' => $completed, 'pending_offers' => $pending, 'rating' => (float)$rating['rating'], 'total_reviews' => (int)$rating['total_reviews']]]);
    }
    public function profile(array $u): never
    {
        $q = $this->db->prepare('SELECT p.*,u.name,u.email FROM profiles p JOIN users u ON u.id=p.user_id WHERE p.user_id=?');
        $q->execute([$u['id']]);
        Response::ok($q->fetch());
    }
    public function updateProfile(array $u): never
    {
        $b = $this->body();
        $allowed = ['display_name', 'full_name', 'phone', 'address', 'service_description', 'lat', 'lng', 'bio'];
        $sets = [];
        $vals = [];
        foreach ($allowed as $f) if (array_key_exists($f, $b)) {
            $sets[] = "$f=?";
            $vals[] = $b[$f] !== '' ? $b[$f] : null;
        }
        if (isset($b['name'])) {
            $this->db->prepare('UPDATE users SET name=? WHERE id=?')->execute([trim($b['name']), $u['id']]);
        }
        if (!$sets) Response::error('Tidak ada field profil yang diperbarui.');
        $vals[] = $u['id'];
        $this->db->prepare('UPDATE profiles SET ' . implode(',', $sets) . ' WHERE user_id=?')->execute($vals);
        Response::ok([], 'Profil diperbarui.');
    }
    public function uploadPhoto(array $u): never
    {
        try {
            $f = Upload::image($_FILES['photo'] ?? [], 'profiles');
            $this->db->prepare('UPDATE profiles SET photo_url=? WHERE user_id=?')->execute([$f['url'], $u['id']]);
            Response::ok(['photo_url' => $f['url']], 'Foto profil diperbarui.');
        } catch (\Throwable $e) {
            Response::error($e->getMessage());
        }
    }
}
