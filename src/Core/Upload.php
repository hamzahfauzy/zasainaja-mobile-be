<?php

namespace App\Core;

final class Upload
{
    public static function image(array $file, string $folder = 'general'): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('File gambar wajib diunggah.');
        }

        $max = (int) (getenv('UPLOAD_MAX_MB') ?: 8) * 1024 * 1024;

        if (($file['size'] ?? 0) > $max) {
            throw new \RuntimeException('Ukuran file melebihi batas.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        if (!isset($allowed[$mime])) {
            throw new \RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
        }

        // Ambil konfigurasi dari .env
        $basePath = getenv('UPLOAD_PATH') ?: 'storage/uploads';
        $baseUrl  = rtrim(getenv('UPLOAD_URL') ?: '/uploads', '/');

        // Normalisasi folder
        $folder = trim($folder, '/');

        if ($folder === '' || preg_match('~(^|/)\.\.(/|$)|[^a-zA-Z0-9/_-]~', $folder)) {
            throw new \RuntimeException('Folder upload tidak valid.');
        }

        // Tentukan lokasi penyimpanan
        $dir = rtrim(
            str_starts_with($basePath, '/')
                ? $basePath
                : dirname(__DIR__, 2) . '/' . $basePath,
            '/'
        ) . '/' . $folder;

        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Gagal membuat direktori upload.');
        }

        $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];

        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new \RuntimeException('Gagal menyimpan file.');
        }

        return [
            'url'  => $baseUrl . '/' . $folder . '/' . $name,
            'name' => $file['name'] ?? $name,
            'mime' => $mime,
            'size' => (int) $file['size'],
        ];
    }
}
