<?php

namespace App\Controllers;

use App\Core\Response;

final class ReviewController extends ApiController
{
    public function index(array $u): never
    {
        $q = $this->db->prepare('SELECT r.*,t.task_code,t.title task_title,cu.name customer_name FROM reviews r JOIN tasks t ON t.id=r.task_id JOIN users cu ON cu.id=r.customer_id WHERE r.partner_id=? ORDER BY r.created_at DESC');
        $q->execute([$u['id']]);
        Response::ok($q->fetchAll());
    }
    public function reply(array $u, array $p): never
    {
        $b = $this->body();
        $this->required($b, ['partner_reply']);
        $q = $this->db->prepare('UPDATE reviews SET partner_reply=?,partner_replied_at=NOW() WHERE id=? AND partner_id=?');
        $q->execute([trim($b['partner_reply']), $p['id'], $u['id']]);
        if (!$q->rowCount()) Response::error('Ulasan tidak ditemukan.', 404);
        Response::ok([], 'Balasan ulasan disimpan.');
    }
}
