# ZasainAja Partner Backend API

**Version:** 0.1.0-staging  
**Stack:** PHP Native 8.2+ (tested with PHP 8.4 CLI), MySQL 8.x, PDO, Nginx + PHP-FPM. No Laravel/framework and no Composer runtime dependency.

## 1. Scope

API untuk aplikasi mitra: login berbasis nomor telepon, validasi persetujuan admin, dashboard, profil, CRUD layanan, portofolio dan multi-image upload, percakapan/pesan, penawaran pekerjaan, penerimaan/penolakan oleh customer, task status, ulasan/balasan, notifikasi.

Database migration `database/migrations/001_schema.sql` adalah DDL yang diberikan pengguna (termasuk ALTER `profiles.lat/lng`). Jangan jalankan migration ini pada database yang sudah berisi tabel dengan nama sama. Gunakan database staging kosong.

## 2. Server requirements

- Ubuntu 24.04/26.04
- PHP 8.4 FPM + extensions: `php8.4-fpm php8.4-mysql php8.4-mbstring php8.4-fileinfo php8.4-curl`
- MySQL 8.x
- Nginx

## 3. Install

```bash
sudo mkdir -p /var/www/zasainaja-backend
sudo chown -R $USER:www-data /var/www/zasainaja-backend
# Extract ZIP contents to that directory
cp .env.example .env
nano .env
```

Create database and restricted DB user in MySQL, then import:

```sql
CREATE DATABASE zasainaja CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'zasainaja_user'@'localhost' IDENTIFIED BY 'USE_A_LONG_RANDOM_PASSWORD';
GRANT SELECT,INSERT,UPDATE,DELETE,CREATE,ALTER,INDEX,REFERENCES ON zasainaja.* TO 'zasainaja_user'@'localhost';
FLUSH PRIVILEGES;
```

Set DB variables in `.env`, then:

```bash
chmod +x scripts/install-db.sh tests/smoke.sh
./scripts/install-db.sh
```

The SQL seed creates `admin`, `customer`, `partner` roles and partner permissions. Create user accounts and assign roles through the existing registration/admin process. Partner login requires `users.is_active=1`, role `partner`, and `partner_applications.status='APPROVED'`.

Set ownership and permissions:

```bash
sudo chown -R www-data:www-data /var/www/zasainaja-backend/storage
sudo find /var/www/zasainaja-backend -type d -exec chmod 755 {} \;
sudo chmod -R 750 /var/www/zasainaja-backend/storage
sudo chmod 640 /var/www/zasainaja-backend/.env
```

Configure Nginx from `deploy/nginx.conf`, adjust root if needed, enable site, test and reload:

```bash
sudo ln -s /etc/nginx/sites-available/zasainaja-api /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo systemctl reload php8.4-fpm
```

Issue TLS certificate using your normal Certbot workflow. Set `APP_URL` and `CORS_ALLOWED_ORIGINS` to exact HTTPS frontend origins.

## 4. Health check

`GET https://api.zasainaja.id/health`

## 5. Authentication

`POST /api/v1/login` JSON: `phone`, `password`, optional `device_name`. The API returns a 64-character bearer token stored in `user_tokens`. Pass it as `Authorization: Bearer TOKEN`. Logout revokes current token. Token lifetime is controlled by `TOKEN_TTL_DAYS`.

## 6. Business flow

1. Admin provisions account, `partner` role and partner application.
2. Admin sets application status `APPROVED`.
3. Mitra logs in, creates services/portfolios and chats with customers.
4. Mitra sends offer via `POST /partner/tasks/offers`; task starts at `PENDING_CUSTOMER`.
5. Customer accepts/rejects through `/customer/tasks/{id}/accept|reject`.
6. Only accepted task can be started by partner. Task status changes are recorded in `task_status_histories`.

Payment is not implemented and no task status means paid. Customer completion confirmation/revision workflow is not in this DDL and must be added before production if required.

## 7. Uploads

Image uploads accept JPG/PNG/WEBP, validate MIME via fileinfo and enforce `UPLOAD_MAX_MB`. Files are stored in `storage/uploads`. Configure backup/retention and consider private object storage for production. Use HTTPS.

## 8. Test

```bash
./tests/smoke.sh
```

Import `postman/ZasainAja-Partner.postman_collection.json` into Postman. API details: `docs/API.md`; OpenAPI starter: `docs/OPENAPI.yaml`.

## 9. Important limitations before production

- This is a staging MVP, not production-certified. Execute real MySQL integration and authorization tests using disposable test data.
- No admin UI/API for approving partner applications is included; approval is performed by admin tooling/SQL in this initial partner backend package.
- Customer account registration and full customer app API are outside this partner-only package; customer accept/reject endpoints are included to complete the offer lifecycle.
- No refresh-token rotation, rate limiting, audit log, queue, push notifications, payment gateway, WebSocket, or automated end-to-end suite yet.
- Task `COMPLETED` endpoint currently records partner's completion submission in the same status because the provided DDL has no `SUBMITTED`/customer-confirmation statuses. Add explicit customer confirmation/revision states before production.
- File URLs are relative paths; configure frontend/API base URL when rendering.
- Ensure reverse proxy forwards `Authorization` header to PHP-FPM.

## 10. Security notes

Never expose `.env`, `src`, `config`, SQL migrations or logs. Use TLS, strong DB credentials, restricted DB grants, least-privilege filesystem permissions, backups, and staging data only. Change all sample credentials before deployment.


## Upgrade ke Customer App v0.2.0

Untuk backend yang sudah terpasang (database lama sudah berisi migration `001_schema.sql`), **jangan jalankan ulang `install-db.sh`**. Setelah backup database, unggah source versi ini lalu jalankan:

```bash
cp .env.example .env # hanya jika .env belum ada; jangan timpa konfigurasi lama
nano .env
bash scripts/upgrade-customer-app.sh
```

Script tersebut hanya menerapkan `database/migrations/002_customer_app.sql`. Untuk instalasi database baru, gunakan `bash scripts/install-db.sh`.
