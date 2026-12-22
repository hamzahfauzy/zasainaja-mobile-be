<?php

namespace App\Controllers;

use App\Core\{Response, Upload};

final class ConversationController extends ApiController
{
  private function participant(int $id, int $uid): array
  {
    $q = $this->db->prepare('SELECT conversations.*, customer.name customer_name, partner.name partner_name FROM conversations LEFT JOIN users customer ON customer.id = conversations.customer_id LEFT JOIN users partner ON partner.id = conversations.partner_id WHERE conversations.id=? AND (conversations.customer_id=? OR conversations.partner_id=?)');
    $q->execute([$id, $uid, $uid]);
    $c = $q->fetch();
    if (!$c) Response::error('Percakapan tidak ditemukan.', 404);
    return $c;
  }
  public function openForCustomer(array $u): never
  {
    if (!in_array('customer', $u['roles'] ?? [], true)) Response::error('Akses khusus pelanggan.', 403);
    $b = $this->body();
    $partner = (int)($b['partner_id'] ?? 0);
    $service = (int)($b['partner_service_id'] ?? 0);
    if ($partner < 1) Response::error('partner_id wajib diisi.');
    $q = $this->db->prepare("SELECT u.id FROM users u JOIN partner_applications a ON a.user_id=u.id AND a.status='APPROVED' WHERE u.id=? AND u.is_active=1");
    $q->execute([$partner]);
    if (!$q->fetchColumn()) Response::error('Mitra tidak ditemukan.', 404);
    if ($service > 0) {
      $q = $this->db->prepare("SELECT id FROM partner_services WHERE id=? AND partner_id=? AND status='ACTIVE'");
      $q->execute([$service, $partner]);
      if (!$q->fetchColumn()) Response::error('Layanan mitra tidak ditemukan.', 404);
    }
    $q = $this->db->prepare("SELECT id FROM conversations WHERE customer_id=? AND partner_id=? AND ((partner_service_id IS NULL AND ?=0) OR partner_service_id=?) AND status='ACTIVE' LIMIT 1");
    $q->execute([$u['id'], $partner, $service, $service]);
    $id = $q->fetchColumn();
    if (!$id) {
      $q = $this->db->prepare("INSERT INTO conversations(customer_id,partner_id,partner_service_id,status) VALUES(?,?,?,'ACTIVE')");
      $q->execute([$u['id'], $partner, $service ?: null]);
      $id = (int)$this->db->lastInsertId();
    }
    Response::ok(['id' => (int)$id], 'Percakapan siap digunakan.', 201);
  }
  public function index(array $u): never
  {
    $q = $this->db->prepare('SELECT
    c.*,
    CASE WHEN c.partner_id = ? THEN cu.name ELSE pa.name END AS other_name,
    CASE WHEN c.partner_id = ? THEN cu.name ELSE pa.name END AS partner_name,
    m.message AS last_message,
    m.message_type AS last_message_type
FROM conversations c
JOIN users cu ON cu.id = c.customer_id
JOIN users pa ON pa.id = c.partner_id
LEFT JOIN conversation_messages m ON m.id = (
    SELECT m2.id
    FROM conversation_messages m2
    WHERE m2.conversation_id = c.id
    ORDER BY m2.id DESC
    LIMIT 1
)
WHERE c.customer_id = ? OR c.partner_id = ?
ORDER BY COALESCE(c.last_message_at, c.created_at) DESC');
    $q->execute([$u['id'], $u['id'], $u['id'], $u['id']]);
    Response::ok($q->fetchAll());
  }
  public function messages(array $u, array $p): never
  {
    $conversation = $this->participant($p['id'], $u['id']);
    $before = (int)($_GET['before_id'] ?? 0);
    $sql = 'SELECT m.*,u.name sender_name,(SELECT a.file_url FROM message_attachments a WHERE a.message_id=m.id ORDER BY a.id LIMIT 1) image_url FROM conversation_messages m JOIN users u ON u.id=m.sender_id WHERE m.conversation_id=?';
    $args = [$p['id']];
    if ($before > 0) {
      $sql .= ' AND m.id<?';
      $args[] = $before;
    }
    $sql .= ' ORDER BY m.id DESC LIMIT 50';
    $q = $this->db->prepare($sql);
    $q->execute($args);
    $items = array_reverse($q->fetchAll());
    $this->db->prepare('UPDATE conversation_messages SET is_read=1,read_at=NOW() WHERE conversation_id=? AND sender_id<>? AND is_read=0')->execute([$p['id'], $u['id']]);
    Response::ok(['conversation' => $conversation, 'messages' => $items]);
  }
  public function send(array $u, array $p): never
  {
    $c = $this->participant($p['id'], $u['id']);
    $b = $this->body();
    $message = trim((string)($b['message'] ?? ''));
    $file = null;
    if (isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
      try {
        $file = Upload::image($_FILES['image'], 'messages');
      } catch (\Throwable $e) {
        Response::error($e->getMessage());
      }
    }
    if ($message === '' && !$file) Response::error('Pesan atau gambar harus diisi.');
    $this->db->beginTransaction();
    try {
      $type = $file ? 'IMAGE' : 'TEXT';
      $q = $this->db->prepare('INSERT INTO conversation_messages(conversation_id,sender_id,message,message_type) VALUES(?,?,?,?)');
      $message = $type == 'TEXT' ? ['text' => $message] : ['file' => $file['url']];
      $message = json_encode($message);
      $q->execute([$p['id'], $u['id'], $message ?: null, $type]);
      $mid = (int)$this->db->lastInsertId();
      if ($file) $this->db->prepare('INSERT INTO message_attachments(message_id,file_url,file_name,mime_type,file_size) VALUES(?,?,?,?,?)')->execute([$mid, $file['url'], $file['name'], $file['mime'], $file['size']]);
      $this->db->prepare('UPDATE conversations SET last_message_at=NOW() WHERE id=?')->execute([$p['id']]);
      $to = (int)($c['customer_id'] == $u['id'] ? $c['partner_id'] : $c['customer_id']);
      $this->notify($to, 'Pesan baru', $type == 'TEXT' ? $message : 'Mengirim gambar.', 'CHAT', 'conversation', $p['id']);
      $this->db->commit();
      Response::ok(['id' => $mid], 'Pesan terkirim.', 201);
    } catch (\Throwable $e) {
      $this->db->rollBack();
      Response::error('Gagal mengirim pesan.'. $e->getMessage(), 500);
    }
  }
  public function createOffer(array $u): never
  {
    $b = $this->body();
    $this->required($b, ['customer_id', 'title', 'description', 'agreed_price']);
    if ((int)$b['customer_id'] === (int)$u['id']) Response::error('Mitra tidak dapat membuat penawaran untuk dirinya sendiri.');
    if (!is_numeric($b['agreed_price']) || (float)$b['agreed_price'] < 0) Response::error('Harga tidak valid.');
    $service = $b['partner_service_id'] ?? null;
    $serviceData = [];
    if ($service) {
      $q = $this->db->prepare("SELECT id FROM partner_services WHERE id=? AND partner_id=? AND status='ACTIVE'");
      $q->execute([$service, $u['id']]);
      $serviceData = $q->fetch(\PDO::FETCH_ASSOC);

      if (!$serviceData) {
          Response::error('Layanan tidak ditemukan.');
      }
    }
    $conv = $b['conversation_id'] ?? null;
    if ($conv) {
      $c = $this->participant((int)$conv, $u['id']);
      if ((int)$c['partner_id'] !== (int)$u['id'] || (int)$c['customer_id'] !== (int)$b['customer_id']) Response::error('Percakapan tidak sesuai dengan pelanggan.', 403);
    }
    $this->db->beginTransaction();
    try {
      $code = 'ZA-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
      $q = $this->db->prepare('INSERT INTO tasks(task_code,conversation_id,partner_service_id,customer_id,partner_id,title,description,scheduled_at,expected_completion_at,agreed_price,status) VALUES(?,?,?,?,?,?,?,?,?,?,?)');
      $q->execute([$code, $conv, $service, $b['customer_id'], $u['id'], trim($b['title']), trim($b['description']), $b['scheduled_at'] ?? null, $b['expected_completion_at'] ?? null, $b['agreed_price'], 'PENDING_CUSTOMER']);
      $id = (int)$this->db->lastInsertId();
      $this->db->prepare('INSERT INTO task_status_histories(task_id,changed_by,old_status,new_status,notes) VALUES(?,? ,NULL,?,?)')->execute([$id, $u['id'], 'PENDING_CUSTOMER', 'Penawaran dibuat oleh mitra.']);

      $q = $this->db->prepare('INSERT INTO conversation_messages(conversation_id,sender_id,message,message_type) VALUES(?,?,?,?)');
      $message = json_encode([
        'task_id' => $id,
        'title'=>trim($b['title']),
        'description'=>trim($b['description']),
        'scheduled_at'=>$b['scheduled_at'],
        'expected_completion_at'=>$b['expected_completion_at'],
        'agreed_price'=>$b['agreed_price'],
        'service' => $serviceData
      ]);
      $q->execute([$conv, $u['id'], $message ?: null, 'TASK']);      

      $this->notify((int)$b['customer_id'], 'Penawaran pekerjaan baru', 'Mitra mengirim penawaran: ' . trim($b['title']), 'TASK', 'task', $id);
      $this->db->commit();
      Response::ok(['id' => $id, 'task_code' => $code, 'status' => 'PENDING_CUSTOMER'], 'Penawaran berhasil dikirim ke pelanggan.', 201);
    } catch (\Throwable $e) {
      $this->db->rollBack();
      Response::error('Gagal membuat penawaran.', 500);
    }
  }
}
