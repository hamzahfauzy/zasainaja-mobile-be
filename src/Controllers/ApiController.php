<?php

namespace App\Controllers;

use App\Core\{Database, FirebaseMessaging, Logger, Response, Request};
use PDO;

abstract class ApiController
{
    protected PDO $db;
    public function __construct()
    {
        $this->db = Database::connection();
    }
    protected function page(string $sql, array $params = []): array
    {
        $page = max(1, (int)(Request::query()['page'] ?? 1));
        $limit = min(100, max(1, (int)(Request::query()['limit'] ?? 15)));
        $offset = ($page - 1) * $limit;
        $q = $this->db->prepare($sql);
        $q->execute($params);
        $rows = $q->fetchAll();
        return ['items' => $rows, 'pagination' => ['page' => $page, 'limit' => $limit, 'count' => count($rows), 'has_more' => count($rows) === $limit]];
    }
    protected function body(): array
    {
        return Request::input();
    }
    protected function required(array $data, array $fields): void
    {
        foreach ($fields as $f) if (!isset($data[$f]) || trim((string)$data[$f]) === '') Response::error("Field {$f} wajib diisi.");
    }
    protected function owned(string $table, int $id, int $owner, string $ownerCol = 'partner_id'): array
    {
        $q = $this->db->prepare("SELECT * FROM {$table} WHERE id=? AND {$ownerCol}=? LIMIT 1");
        $q->execute([$id, $owner]);
        $r = $q->fetch();
        if (!$r) Response::error('Data tidak ditemukan.', 404);
        return $r;
    }
    protected function notify(int $user, string $title, string $message, string $type, ?string $ref = null, ?int $refId = null): void
    {
        $q = $this->db->prepare('INSERT INTO notifications(user_id,title,message,type,reference_type,reference_id) VALUES(?,?,?,?,?,?)');
        $q->execute([$user, $title, $message, $type, $ref, $refId]);
        Logger::info('Trying send notif to '. $user . ' ' . $message);
        try {
            //code...
            $firebase = new FirebaseMessaging(
                $this->db
            );

            $messageData = in_array($type, ['CHAT','TASK']) ? json_decode($message) : $message;
            $message = $type == 'CHAT' ? $messageData->text : ($type == 'TASK' ? '[Pekerjaan] '.$messageData->title : $message);
    
            $firebase->sendToUser(
                $user,
                $title,
                $message,
                [
                    'type' => $type,
                    'reference_type' => $ref,
                    'reference_id' => $refId
                ],
                null
            );

            Logger::info('Notif sent');
        } catch (\Throwable $th) {
            //throw $th;
            Logger::error($th->getMessage());
        }
        
    }
}
