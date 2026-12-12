<?php

namespace App\Controllers;

use App\Core\Response;

final class ServiceController extends ApiController
{
    public function index(array $u): never
    {
        $sql = 'SELECT s.*,c.name category_name,c.slug category_slug FROM partner_services s JOIN service_categories c ON c.id=s.category_id WHERE s.status="ACTIVE" AND s.partner_id=?';
        $p = [$u['id']];
        $b = $this->body();
        $q = $_GET['search'] ?? '';
        if ($q !== '') {
            $sql .= ' AND (s.name LIKE ? OR s.description LIKE ?)';
            $p[] = "%$q%";
            $p[] = "%$q%";
        }
        if (isset($_GET['status']) && in_array($_GET['status'], ['ACTIVE', 'INACTIVE'], true)) {
            $sql .= ' AND s.status=?';
            $p[] = $_GET['status'];
        }
        $sql .= ' ORDER BY s.created_at DESC LIMIT ' . min(100, max(1, (int)($_GET['limit'] ?? 15))) . ' OFFSET ' . (max(0, (int)($_GET['page'] ?? 1) - 1) * min(100, max(1, (int)($_GET['limit'] ?? 15))));
        Response::ok($this->page($sql, $p)['items']);
    }
    public function categories(): never
    {
        $q = $this->db->query("SELECT id,parent_id,name,slug,description,icon FROM service_categories WHERE status='ACTIVE' ORDER BY name");
        Response::ok($q->fetchAll());
    }
    public function create(array $u): never
    {
        $b = $this->body();
        $this->required($b, ['category_id', 'name']);
        $c = $this->db->prepare("SELECT id FROM service_categories WHERE id=? AND status='ACTIVE'");
        $c->execute([(int)$b['category_id']]);
        if (!$c->fetchColumn()) Response::error('Kategori tidak aktif atau tidak ditemukan.');
        $price = $b['price'] ?? null;
        if ($price !== null && (!is_numeric($price) || (float)$price < 0)) Response::error('Harga tidak valid.');
        $type = $b['price_type'] ?? 'NEGOTIABLE';
        if (!in_array($type, ['FIXED', 'STARTING_FROM', 'NEGOTIABLE'], true)) Response::error('Tipe harga tidak valid.');
        $q = $this->db->prepare('INSERT INTO partner_services(partner_id,category_id,name,description,price,price_type,status) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$u['id'], (int)$b['category_id'], trim($b['name']), $b['description'] ?? null, $price, $type, 'ACTIVE']);
        Response::ok(['id' => (int)$this->db->lastInsertId()], 'Layanan berhasil ditambahkan.', 201);
    }
    public function update(array $u, array $p): never
    {
        $this->owned('partner_services', $p['id'], $u['id']);
        $b = $this->body();
        $fields = ['category_id', 'name', 'description', 'price', 'price_type', 'status'];
        $set = [];
        $v = [];
        foreach ($fields as $f) if (array_key_exists($f, $b)) {
            $set[] = "$f=?";
            $v[] = $b[$f];
        }
        if (!$set) Response::error('Tidak ada perubahan.');
        if (isset($b['status']) && !in_array($b['status'], ['ACTIVE', 'INACTIVE'], true)) Response::error('Status tidak valid.');
        $v[] = $p['id'];
        $v[] = $u['id'];
        $this->db->prepare('UPDATE partner_services SET ' . implode(',', $set) . ' WHERE id=? AND partner_id=?')->execute($v);
        Response::ok([], 'Layanan diperbarui.');
    }
    public function delete(array $u, array $p): never
    {
        $this->owned('partner_services', $p['id'], $u['id']);
        $this->db->prepare("UPDATE partner_services SET status='INACTIVE' WHERE id=? AND partner_id=?")->execute([$p['id'], $u['id']]);
        Response::ok([], 'Layanan dinonaktifkan.');
    }
}
