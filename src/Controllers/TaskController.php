<?php

namespace App\Controllers;

use App\Core\Response;

final class TaskController extends ApiController
{
    public function index(array $u): never
    {
        $sql = 'SELECT t.*,cu.name customer_name,pa.name partner_name FROM tasks t JOIN users cu ON cu.id=t.customer_id JOIN users pa ON pa.id=t.partner_id WHERE t.partner_id=?';
        $args = [$u['id']];
        if (isset($_GET['status'])) {
            $sql .= ' AND t.status=?';
            $args[] = $_GET['status'];
        }
        $sql .= ' ORDER BY t.created_at DESC LIMIT ' . min(100, max(1, (int)($_GET['limit'] ?? 15))) . ' OFFSET ' . (max(0, (int)($_GET['page'] ?? 1) - 1) * min(100, max(1, (int)($_GET['limit'] ?? 15))));
        $q = $this->db->prepare($sql);
        $q->execute($args);
        Response::ok($q->fetchAll());
    }
    public function show(array $u, array $p): never
    {
        $q = $this->db->prepare('SELECT t.*,cu.name customer_name,pa.name partner_name FROM tasks t JOIN users cu ON cu.id=t.customer_id JOIN users pa ON pa.id=t.partner_id WHERE t.id=? AND t.partner_id=?');
        $q->execute([$p['id'], $u['id']]);
        $task = $q->fetch();
        if (!$task) Response::error('Pekerjaan tidak ditemukan.', 404);
        $h = $this->db->prepare('SELECT h.*,u.name changed_by_name FROM task_status_histories h LEFT JOIN users u ON u.id=h.changed_by WHERE h.task_id=? ORDER BY h.id');
        $h->execute([$p['id']]);
        Response::ok(['task' => $task, 'histories' => $h->fetchAll()]);
    }
    private function transition(array $u, int $id, string $next, array $allowed, string $note = ''): never
    {
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT * FROM tasks WHERE id=? AND partner_id=? FOR UPDATE');
            $q->execute([$id, $u['id']]);
            $t = $q->fetch();
            if (!$t) {
                $this->db->rollBack();
                Response::error('Pekerjaan tidak ditemukan.', 404);
            }
            if (!in_array($t['status'], $allowed, true)) {
                $this->db->rollBack();
                Response::error('Transisi status tidak diizinkan.', 409, ['current_status' => $t['status']]);
            }
            $sets = ['status=?', 'updated_at=NOW()'];
            $vals = [$next];
            if ($next === 'IN_PROGRESS') $sets[] = 'started_at=NOW()';
            if ($next === 'COMPLETED') $sets[] = 'completed_at=NOW()';
            $vals[] = $id;
            $this->db->prepare('UPDATE tasks SET ' . implode(',', $sets) . ' WHERE id=?')->execute($vals);
            $this->db->prepare('INSERT INTO task_status_histories(task_id,changed_by,old_status,new_status,notes) VALUES(?,?,?,?,?)')->execute([$id, $u['id'], $t['status'], $next, $note]);
            $this->notify((int)$t['customer_id'], 'Status pekerjaan diperbarui', 'Status pekerjaan ' . $t['task_code'] . ' menjadi ' . $next, 'TASK', 'task', $id);
            $this->db->commit();
            Response::ok(['status' => $next], 'Status pekerjaan diperbarui.');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            Response::error('Gagal memperbarui pekerjaan.', 500);
        }
    }
    public function start(array $u, array $p): never
    {
        $this->transition($u, $p['id'], 'IN_PROGRESS', ['ACCEPTED']);
    }
    public function complete(array $u, array $p): never
    {
        $this->transition($u, $p['id'], 'WAITING_CUSTOMER_CONFIRMATION', ['IN_PROGRESS'], 'Mitra mengajukan pekerjaan untuk dikonfirmasi pelanggan.');
    }
    public function cancel(array $u, array $p): never
    {
        $b = $this->body();
        $this->transition($u, $p['id'], 'CANCELLED', ['PENDING_CUSTOMER', 'ACCEPTED', 'IN_PROGRESS', 'WAITING_CUSTOMER_CONFIRMATION'], (string)($b['reason'] ?? 'Dibatalkan oleh mitra.'));
    }
    public function customerIndex(array $u): never
    {
        $sql = 'SELECT t.*,pa.name partner_name,p.display_name partner_display_name FROM tasks t JOIN users pa ON pa.id=t.partner_id LEFT JOIN profiles p ON p.user_id=pa.id WHERE t.customer_id=?';
        $args = [$u['id']];
        if (isset($_GET['status']) && $_GET['status'] !== '') {
            $sql .= ' AND t.status=?';
            $args[] = $_GET['status'];
        }
        $sql .= ' ORDER BY t.created_at DESC LIMIT ' . min(100, max(1, (int)($_GET['limit'] ?? 20)));
        $q = $this->db->prepare($sql);
        $q->execute($args);
        Response::ok($q->fetchAll());
    }
    public function customerShow(array $u, array $p): never
    {
        $q = $this->db->prepare('SELECT t.*,pa.name partner_name,pp.display_name partner_display_name,pp.phone partner_phone,pp.address partner_address,ps.name service_name FROM tasks t JOIN users pa ON pa.id=t.partner_id LEFT JOIN profiles pp ON pp.user_id=pa.id LEFT JOIN partner_services ps ON ps.id=t.partner_service_id WHERE t.id=? AND t.customer_id=?');
        $q->execute([$p['id'], $u['id']]);
        $task = $q->fetch();
        if (!$task) Response::error('Pekerjaan tidak ditemukan.', 404);
        $h = $this->db->prepare('SELECT h.*,u.name changed_by_name FROM task_status_histories h LEFT JOIN users u ON u.id=h.changed_by WHERE h.task_id=? ORDER BY h.id');
        $h->execute([$p['id']]);
        $a = $this->db->prepare("SELECT id,file_url,file_name,mime_type,attachment_type,created_at FROM task_attachments WHERE task_id=? ORDER BY id");
        $a->execute([$p['id']]);
        Response::ok(['task' => $task, 'histories' => $h->fetchAll(), 'attachments' => $a->fetchAll()]);
    }
    public function customerCancel(array $u, array $p): never
    {
        $b = $this->body();
        $reason = trim((string)($b['reason'] ?? ''));
        if ($reason === '') Response::error('Alasan pembatalan wajib diisi.');
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT * FROM tasks WHERE id=? AND customer_id=? FOR UPDATE');
            $q->execute([$p['id'], $u['id']]);
            $t = $q->fetch();
            if (!$t) {
                $this->db->rollBack();
                Response::error('Pekerjaan tidak ditemukan.', 404);
            }
            if (!in_array($t['status'], ['ACCEPTED', 'IN_PROGRESS', 'WAITING_CUSTOMER_CONFIRMATION'], true)) {
                $this->db->rollBack();
                Response::error('Pekerjaan pada status ini tidak dapat dibatalkan.', 409, ['current_status' => $t['status']]);
            }
            $this->db->prepare("UPDATE tasks SET status='CANCELLED',customer_notes=?,updated_at=NOW() WHERE id=?")->execute([$reason, $p['id']]);
            $this->db->prepare('INSERT INTO task_status_histories(task_id,changed_by,old_status,new_status,notes) VALUES(?,?,?,?,?)')->execute([$p['id'], $u['id'], $t['status'], 'CANCELLED', $reason]);
            $this->notify((int)$t['partner_id'], 'Pekerjaan dibatalkan pelanggan', 'Pekerjaan ' . $t['task_code'] . ' dibatalkan. Alasan: ' . $reason, 'TASK', 'task', (int)$p['id']);
            $this->db->commit();
            Response::ok(['status' => 'CANCELLED'], 'Pekerjaan berhasil dibatalkan.');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            Response::error('Gagal membatalkan pekerjaan.', 500);
        }
    }
    public function customerConfirm(array $u, array $p): never
    {
        $b = $this->body();
        $reason = trim((string)($b['reason'] ?? ''));
        if ($reason === '') Response::error('Alasan pembatalan wajib diisi.');
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT * FROM tasks WHERE id=? AND customer_id=? FOR UPDATE');
            $q->execute([$p['id'], $u['id']]);
            $t = $q->fetch();
            if (!$t) {
                $this->db->rollBack();
                Response::error('Pekerjaan tidak ditemukan.', 404);
            }
            if (!in_array($t['status'], ['ACCEPTED', 'IN_PROGRESS', 'WAITING_CUSTOMER_CONFIRMATION'], true)) {
                $this->db->rollBack();
                Response::error('Pekerjaan pada status ini tidak dapat dibatalkan.', 409, ['current_status' => $t['status']]);
            }
            $this->db->prepare("UPDATE tasks SET status='ACCEPTED',updated_at=NOW() WHERE id=?")->execute([$p['id']]);
            $this->db->prepare('INSERT INTO task_status_histories(task_id,changed_by,old_status,new_status) VALUES(?,?,?,?)')->execute([$p['id'], $u['id'], $t['status'], 'ACCEPTED']);
            $this->notify((int)$t['partner_id'], 'Pekerjaan diterima oleh pelanggan', 'Pekerjaan ' . $t['task_code'] . ' diterima.', 'TASK', 'task', (int)$p['id']);
            $this->db->commit();
            Response::ok(['status' => 'ACCEPTED'], 'Pekerjaan berhasil diterima.');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            Response::error('Gagal menerima pekerjaan.', 500);
        }
    }
    public function customerComplete(array $u, array $p): never
    {
        $b = $this->body();
        $rating = (int)($b['rating'] ?? 0);
        $review = trim((string)($b['review'] ?? $b['ulasan'] ?? ''));
        if ($rating < 1 || $rating > 5) Response::error('Rating wajib antara 1 sampai 5.');
        $files = $_FILES['images'] ?? ($_FILES['image'] ?? null);
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT * FROM tasks WHERE id=? AND customer_id=? FOR UPDATE');
            $q->execute([$p['id'], $u['id']]);
            $t = $q->fetch();
            if (!$t) {
                $this->db->rollBack();
                Response::error('Pekerjaan tidak ditemukan.', 404);
            }
            if (!in_array($t['status'], ['IN_PROGRESS', 'WAITING_CUSTOMER_CONFIRMATION'], true)) {
                $this->db->rollBack();
                Response::error('Pekerjaan belum dapat dikonfirmasi.', 409, ['current_status' => $t['status']]);
            }
            $this->db->prepare("UPDATE tasks SET status='COMPLETED',completed_at=NOW(),updated_at=NOW() WHERE id=?")->execute([$p['id']]);
            $this->db->prepare('INSERT INTO task_status_histories(task_id,changed_by,old_status,new_status,notes) VALUES(?,?,?,?,?)')->execute([$p['id'], $u['id'], $t['status'], 'COMPLETED', 'Pekerjaan dikonfirmasi selesai oleh pelanggan.']);
            $this->db->prepare('INSERT INTO reviews(task_id,customer_id,partner_id,rating,review) VALUES(?,?,?,?,?)')->execute([$p['id'], $u['id'], $t['partner_id'], $rating, $review ?: null]);
            if ($files && isset($files['name'])) {
                $list = is_array($files['name']) ? $files['name'] : [$files['name']];
                foreach (array_keys($list) as $i) {
                    $one = [];
                    foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $k) $one[$k] = is_array($files[$k] ?? null) ? $files[$k][$i] : ($files[$k] ?? null);
                    if (($one['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                    $f = Upload::image($one, 'task-completions');
                    $this->db->prepare("INSERT INTO task_attachments(task_id,uploader_id,file_url,file_name,mime_type,file_size,attachment_type) VALUES(?,?,?,?,?,?,'COMPLETION')")->execute([$p['id'], $u['id'], $f['url'], $f['name'], $f['mime'], $f['size']]);
                }
            }
            $this->notify((int)$t['partner_id'], 'Pekerjaan dikonfirmasi selesai', 'Pelanggan telah mengonfirmasi pekerjaan ' . $t['task_code'] . ' dan memberikan ulasan.', 'TASK', 'task', (int)$p['id']);
            $this->db->commit();
            Response::ok(['status' => 'COMPLETED', 'rating' => $rating], 'Pekerjaan berhasil dikonfirmasi. Terima kasih atas ulasan Anda.');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            Response::error('Gagal mengonfirmasi pekerjaan: ' . $e->getMessage(), 500);
        }
    }
    public function customerDecision(array $u, array $p, string $decision): never
    {
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare('SELECT * FROM tasks WHERE id=? AND customer_id=? FOR UPDATE');
            $q->execute([$p['id'], $u['id']]);
            $t = $q->fetch();
            if (!$t) {
                $this->db->rollBack();
                Response::error('Penawaran tidak ditemukan.', 404);
            }
            if ($t['status'] !== 'PENDING_CUSTOMER') {
                $this->db->rollBack();
                Response::error('Penawaran sudah diproses.', 409);
            }
            $next = $decision === 'accept' ? 'ACCEPTED' : 'REJECTED';
            $reason = $this->body()['reason'] ?? null;
            $this->db->prepare('UPDATE tasks SET status=?,responded_at=NOW(),rejection_reason=? WHERE id=?')->execute([$next, $decision === 'reject' ? $reason : null, $p['id']]);
            $this->db->prepare('INSERT INTO task_status_histories(task_id,changed_by,old_status,new_status,notes) VALUES(?,?,?,?,?)')->execute([$p['id'], $u['id'], 'PENDING_CUSTOMER', $next, $reason]);
            $this->notify((int)$t['partner_id'], 'Penawaran ditanggapi pelanggan', 'Penawaran ' . $t['task_code'] . ' ' . $next, 'TASK', 'task', $p['id']);
            $this->db->commit();
            Response::ok(['status' => $next], 'Penawaran berhasil diproses.');
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            Response::error('Gagal memproses penawaran.', 500);
        }
    }
}
