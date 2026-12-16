# Deployment, Security, Backup & Incident Runbook — i2ndstore ERP

Dokumen ini merupakan panduan operasional standar untuk environment **Staging** dan **Production** sesuai **PRD-12**.

> **Keamanan Kredensial:** Jangan pernah menyimpan password, API key, token, atau kredensial database production di dalam repository Git. Semua rahasia wajib disuntikkan melalui environment / secret manager pada server target.

---

## 1. Pemisahan Environment & Hardening Keamanan

| Aspek | Development | Staging | Production |
| :--- | :--- | :--- | :--- |
| `APP_ENV` / `APP_DEBUG` | `local` / `true` | `staging` / `false` | `production` / `false` |
| Transport | HTTP local | HTTPS (TLS 1.2+) | HTTPS wajib + HSTS |
| Session Cookie | Lax | `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` | `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax` |
| Database User | Local dev user | Least-privilege app user (tanpa `SUPER`/`DROP DATABASE`) | Least-privilege app user (hanya DML + DDL terbatas saat deploy) |
| Private Attachments | `storage/app/private` | Private disk (`local`) + policy auth | Private disk / private S3 bucket (SSE-KMS) |
| Audit Logs | Append-only | Append-only (`AuditLog` immutable) | Append-only + backup eksternal |

### Checklist Keamanan Pra-Release
1. Pastikan `APP_DEBUG=false`, `APP_KEY` unik per environment, dan `SESSION_DRIVER=database` (atau Redis) dengan `SESSION_ENCRYPT=true`.
2. Aktifkan rate limiting login (sudah diterapkan pada `AuthSessionController`: 5 percobaan/60 detik) dan batasi akses `/health` di reverse proxy jika hanya untuk internal monitoring.
3. Jalankan `composer audit` dan `npm audit --omit=dev` sebelum release.
4. Pastikan file `.env` memiliki permission `chmod 600 .env` dan tidak berada di webroot `public/`.

---

## 2. Prosedur Deployment (Staging & Production)

### Langkah Deploy Terkendali
```bash
# 1. Buat pre-migration backup terenkripsi terlebih dahulu (WAJIB)
./scripts/backup-db.sh   # atau perintah mysqldump di Bagian 3

# 2. Aktifkan maintenance mode
php artisan down --retry=60

# 3. Tarik release terbaru & install dependency production
composer install --no-dev --optimize-autoloader --no-interaction
npm ci && npm run build

# 4. Jalankan migration
php artisan migrate --force

# 5. Refresh cache konfigurasi, route, dan view
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 6. Restart queue worker agar memuat kode terbaru
php artisan queue:restart

# 7. Verifikasi health check lokal
curl -fsS http://127.0.0.1/health

# 8. Matikan maintenance mode
php artisan up
```

### Rencana Rollback Migration
1. Jika terjadi kegagalan saat atau segera setelah deploy:
   - Aktifkan `php artisan down`.
   - Rollback migration batch terakhir: `php artisan migrate:rollback --step=<jumlah_migration> --force`.
   - Kembalikan release artifact sebelumnya dan jalankan `php artisan config:cache && php artisan route:cache && php artisan queue:restart`.
   - Jika terjadi inkonsistensi data setelah traffic masuk, restore dari snapshot pre-migration backup (Bagian 3).

---

## 3. Backup Terenkripsi & Restore Drill (MariaDB)

### Backup Harian Terenkripsi (Cron / Offsite Storage)
```bash
TIMESTAMP=$(date -u +"%Y%m%dT%H%M%SZ")
BACKUP_FILE="/var/backups/i2ndstore/i2ndstore_${TIMESTAMP}.sql.gz.enc"

mariadb-dump \
  --single-transaction \
  --routines \
  --triggers \
  --hex-blob \
  -h "${DB_HOST}" -u "${DB_BACKUP_USER}" -p"${DB_BACKUP_PASSWORD}" \
  "${DB_DATABASE}" \
  | gzip -9 \
  | openssl enc -aes-256-cbc -pbkdf2 -salt -pass env:BACKUP_PASSPHRASE -out "${BACKUP_FILE}"
```

### Prosedur Restore Drill (Staging)
Lakukan restore drill secara berkala minimal 1x per bulan di environment staging:
```bash
# 1. Dekripsi & restore ke database staging terpisah
openssl enc -d -aes-256-cbc -pbkdf2 -pass env:BACKUP_PASSPHRASE -in "${BACKUP_FILE}" \
  | gunzip \
  | mariadb -h "${STAGING_DB_HOST}" -u "${STAGING_DB_USER}" -p"${STAGING_DB_PASSWORD}" "${STAGING_DB_DATABASE}"

# 2. Verifikasi integritas data pasca-restore
php artisan migrate:status
php artisan tinker --execute="echo 'Sales: '.App\Models\Sale::count().', Journals: '.App\Models\FinancialTransaction::count();"
```

---

## 4. Process Supervisor (Queue Worker & Scheduler)

Contoh konfigurasi `/etc/supervisor/conf.d/i2ndstore-worker.conf`:
```ini
[program:i2ndstore-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/i2ndstore/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/i2ndstore/storage/logs/worker.log
stopwaitsecs=3600
```

Cron Scheduler (`/etc/cron.d/i2ndstore`):
```cron
* * * * * www-data cd /var/www/i2ndstore && php artisan schedule:run >> /dev/null 2>&1
```

---

## 5. Monitoring & Incident Response Runbook

### Metrik Monitoring Wajib
- **Aplikasi:** HTTP 5xx rate, P95 latency endpoint POS (`/sales/pos/checkout`), error log (`storage/logs/laravel.log`).
- **Health Endpoint:** Monitor `GET /health` setiap 30 detik (memeriksa koneksi DB & app uptime).
- **Queue & Scheduler:** Pantau tabel `failed_jobs` dan keterlambatan worker.
- **Database & Storage:** CPU, connection pool, slow query log, disk usage `/var/lib/mysql` dan `storage/app/private`.

### Penanganan Insiden Cepat
1. **Checkout POS lambat / deadlock spike:** Periksa `SHOW ENGINE INNODB STATUS` pada MariaDB, pastikan index pada `stock_balances`, `product_serials`, dan `document_sequences` aktif, serta cek long-running transactions.
2. **Ketidaksesuaian saldo stok / AP-AR:** Jalankan rekonsiliasi bawaan (`GET /inventory/balances/reconcile` dan `PaymentAllocationService::reconcileAllocations()`). Jangan ubah data `POSTED` secara manual — gunakan dokumen reversal atau stock adjustment yang melalui approval.
3. **Kredensial bocor / akses mencurigakan:** Nonaktifkan user melalui modul Pengguna (`is_active = false`, otomatis mencabut sesi aktif oleh `EnsureUserIsActive`), audit aktivitas pada `/governance/audit-logs`, dan rotasi secret terkait.
