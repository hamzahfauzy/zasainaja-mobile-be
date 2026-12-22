<?php

namespace App\Controllers;

use App\Core\Response;

final class NotificationController extends ApiController
{
    public function index(array $u): never
    {
        $q = $this->db->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50');
        $q->execute([$u['id']]);
        
        $this->db->prepare('UPDATE notifications SET is_read=1,read_at=NOW() WHERE user_id=? AND is_read=0')->execute([$u['id']]);
        Response::ok($q->fetchAll());
    }
    public function read(array $u, array $p): never
    {
        $q = $this->db->prepare('UPDATE notifications SET is_read=1,read_at=NOW() WHERE id=? AND user_id=?');
        $q->execute([$p['id'], $u['id']]);
        if (!$q->rowCount()) Response::error('Notifikasi tidak ditemukan.', 404);
        Response::ok([], 'Notifikasi ditandai dibaca.');
    }
    public function readAll(array $u): never
    {
        $this->db->prepare('UPDATE notifications SET is_read=1,read_at=NOW() WHERE user_id=? AND is_read=0')->execute([$u['id']]);
        Response::ok([], 'Semua notifikasi ditandai dibaca.');
    }
}
