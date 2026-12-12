<?php

namespace App\Controllers;

use App\Core\{Response, Upload};

final class PortfolioController extends ApiController
{
    public function index(array $u): never
    {
        $q = $this->db->prepare('SELECT p.*,s.name service_name,(SELECT COUNT(*) FROM portfolio_images pi WHERE pi.portfolio_id=p.id) image_count FROM portfolios p LEFT JOIN partner_services s ON s.id=p.partner_service_id WHERE p.partner_id=? ORDER BY p.created_at DESC');
        $q->execute([$u['id']]);
        Response::ok($q->fetchAll());
    }
    public function create(array $u): never
    {
        $b = $this->body();
        $this->required($b, ['title']);
        $service = $b['partner_service_id'] ?? null;
        if ($service) {
            $q = $this->db->prepare('SELECT id FROM partner_services WHERE id=? AND partner_id=?');
            $q->execute([$service, $u['id']]);
            if (!$q->fetchColumn()) Response::error('Layanan tidak ditemukan.');
        }
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('INSERT INTO portfolios(partner_id,partner_service_id,title,description) VALUES(?,?,?,?)');
            $q->execute([$u['id'], $service, trim($b['title']), $b['description'] ?? null]);
            $id = (int)$this->db->lastInsertId();
            $files = $_FILES['images'] ?? null;
            if ($files && is_array($files['name'])) {
                for ($i = 0; $i < count($files['name']); $i++) {
                    if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
                    $one = [];
                    foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $k) $one[$k] = $files[$k][$i];
                    $f = Upload::image($one, 'portfolios');
                    $this->db->prepare('INSERT INTO portfolio_images(portfolio_id,image_url,sort_order) VALUES(?,?,?)')->execute([$id, $f['url'], $i]);
                }
            }
            $this->db->commit();
            Response::ok(['id' => $id], 'Portofolio dibuat.', 201);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            Response::error($e->getMessage(), 422);
        }
    }
    public function delete(array $u, array $p): never
    {
        $this->owned('portfolios', $p['id'], $u['id']);
        $this->db->prepare('DELETE FROM portfolios WHERE id=? AND partner_id=?')->execute([$p['id'], $u['id']]);
        Response::ok([], 'Portofolio dihapus.');
    }
}
