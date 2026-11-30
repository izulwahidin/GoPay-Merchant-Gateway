# Wahidin Solutions Hub · GoPay Merchant Gateway

> Gateway GoPay Merchant self-hosted berbasis **PHP + SQLite**, hasil porting dari
> [gopay-api-gateaway](https://github.com/ahmadzakiyox/gopay-api-gateaway) (Node.js)
> dengan tiga penyesuaian utama: **login OTP via web**, **webhook**, dan **multi-tenant**.

**Nama repo GitHub yang disarankan** (namespace `WahidinSolutionsHub`):

```
WahidinSolutionsHub/gopay-merchant-gateway-php
```

Alternatif: `WahidinSolutionsHub/gopay-gateway-php` atau `WahidinSolutionsHub/gopay-qris-gateway`.
Nama paket Composer sudah disesuaikan: `wahidinsolutionshub/gopay-merchant-gateway`.

---

## Fitur

- **Login OTP berbasis web** — permintaan & verifikasi OTP GoBiz lewat browser; token di-refresh otomatis.
- **QRIS dinamis EMVCo** — parser TLV + CRC16, halaman checkout dengan countdown, cek manual, auto-poll 8 detik.
- **Webhook** — `payment.paid`, `payment.expired`, `webhook.test`; HMAC-SHA256, antrean, retry, dan UI monitoring.
- **Multi-tenant** — setiap tenant punya API key, QRIS statis, merchant ID, sesi GoPay, URL + secret webhook sendiri.
- **Keamanan** — CSRF, rate limiting, validasi URL webhook (anti-SSRF), security headers, API key di-hash.
- **UI modern** — design system Swiss/fintech, Alpine.js (vendored lokal), aksesibel & responsif.

> ⚠️ Project **tidak resmi**, tidak berafiliasi dengan GoTo Gojek Tokopedia Tbk.
> Gunakan dengan bijak; polling agresif dapat memicu pembatasan akun.

---

## Kebutuhan

- PHP ≥ 8.2 dengan ekstensi `pdo_sqlite`, `curl`, `json`, `mbstring`, `openssl`
- Composer ≥ 2
- SQLite (berupa file; tidak perlu server database)
- Akun GoBiz / GoFood Merchant aktif + QRIS statis

---

## Cara pakai & menjalankan

### 1. Clone & install

```bash
git clone https://github.com/WahidinSolutionsHub/gopay-merchant-gateway-php.git
cd gopay-merchant-gateway-php
composer install
cp .env.example .env
php bin/migrate.php          # opsional: migrasi juga jalan otomatis saat request pertama
```

### 2. Konfigurasi `.env` (minimal)

```dotenv
DB_PATH=data/gateway.sqlite
APP_BASE_URL=https://gopay.domainkamu.com   # opsional; auto-detect jika kosong
APP_TIMEZONE=Asia/Jakarta
LOG_LEVEL=info
```

Tidak perlu variabel untuk versi GoBiz — aplikasi mendeteksi `x-appversion` otomatis
dari portal dan menyimpannya di `data/cache/gobiz_app_version.json`.

Jika di belakang reverse proxy dan ingin header `X-Forwarded-*` dipercaya:

```dotenv
TRUSTED_PROXIES=127.0.0.1,10.0.0.5
```

### 3. Jalankan

Development:

```bash
php -S 127.0.0.1:8000 -t public
```

Buka `http://127.0.0.1:8000`.

Produksi: arahkan document root ke `public/`. Contoh Nginx:

```nginx
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location ~ \.php$ {
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    fastcgi_index index.php;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
}
```

Apache: `.htaccess` di `public/` sudah disediakan.

### 4. Cron (wajib untuk webhook & expiry)

```bash
# crontab -e  — tiap 5 menit
*/5 * * * * cd /path/ke/gopay-merchant-gateway-php && php bin/cron.php >> data/cron.log 2>&1
```

Cron menyegarkan token yang hampir expired, menandai QRIS kedaluwarsa,
mengirim antrean webhook, serta membersihkan log/claim/rate-limit lama.

### 5. Alur pertama kali

1. Buka `/register` → isi nama tenant, nomor HP GoBiz, dan QRIS statis. **Simpan API key** (tampil sekali).
2. Buka `/login` → masukkan nomor HP yang sama → masukkan kode OTP dari GoBiz.
3. Buka `/dashboard/settings` → atur merchant ID, URL + secret webhook, toggle aktif;
   API key bisa dirotasi di halaman yang sama.
4. Buat QRIS lewat API (di bawah), bagikan `qris_url` ke pembeli.

---

## API

Autentikasi: header `X-Api-Key: <API_KEY>` atau query `?api_key=<API_KEY>`.

| Endpoint | Method | Keterangan |
| --- | --- | --- |
| `/health`, `/api/health` | GET | Health check (publik) |
| `/token-status` | GET | Status sesi GoPay tenant |
| `/create-qris?amount=25000` | GET/POST | Buat QRIS dinamis (5 menit) |
| `/qr/{qris_id}` | GET | Halaman checkout; `?format=raw` untuk gambar |
| `/api/qr-status/{qris_id}` | GET | Status publik (tanpa API key, di-rate-limit) |
| `/check-payment?amount=25000&trx_id=TRX-XXX` | GET/POST | Cek pembayaran server-to-server |
| `/transactions?startTime=...&endTime=...&pageSize=20` | GET | Riwayat mutasi |
| `/transactions/all` | GET | Mutasi bulan berjalan |
| `/api/logs` | GET | Log aktivitas tenant |

Contoh:

```bash
curl "https://gopay.domainkamu.com/create-qris?amount=25000" \
  -H "X-Api-Key: API_KEY_ANDA"

curl "https://gopay.domainkamu.com/check-payment?amount=25000&trx_id=TRX-XXXX" \
  -H "X-Api-Key: API_KEY_ANDA"
```

`trx_id` adalah scope klaim: satu transaksi GoPay hanya bisa diklaim satu payment,
sehingga dua QRIS dengan nominal sama tidak saling klaim.

---

## Webhook

Atur di `/dashboard/settings`: URL, secret (min. 16 karakter), toggle aktif. Hanya
host publik http/https pada port 80/443 yang diterima ( URL internal/private ditolak ).

- Method `POST`, body JSON mentah
- Header: `X-Gopay-Event`, `X-Gopay-Delivery`, `X-Gopay-Signature: sha256=<HMAC-SHA256(body, secret)>`
- Event: `payment.paid`, `payment.expired`, `webhook.test`
- Retry: 5 attempt — 1m, 5m, 15m, 1 jam. Status antrean: `/dashboard/webhooks`
- Tombol **Kirim Test** mengirim `webhook.test` langsung

Verifikasi penerima:

```php
$signature = $_SERVER['HTTP_X_GOPAY_SIGNATURE'] ?? '';
$expected  = 'sha256=' . hash_hmac('sha256', file_get_contents('php://input'), SECRET);
if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    exit;
}
```

---

## Auto-refresh token & versi GoBiz

- Token di-refresh otomatis saat ≤ 5 menit menjelang expired, atau saat GoPay membalas 401.
- Cron juga menyegarkan semua tenant yang tokennya hampir expired.
- `x-appversion` diambil otomatis dari `https://portal.gofoodmerchant.co.id/` lalu di-cache.
  Jika GoBiz menolak karena versi usang, versi di-refresh dan request diulang sekali.
  Paksa refresh: `php bin/refresh-gobiz-version.php`.

---

## Keamanan

- CSRF token di semua form web; cookie `HttpOnly` + `SameSite=Lax`; session di-regenerate saat login.
- API key disimpan sebagai SHA-256; hanya ditampilkan sekali saat dibuat/dirotasi.
- Rate limit: OTP request/verify, registrasi, dan pengecekan status QR publik.
- Webhook URL divalidasi (skema, port, kredensial, IP private/loopback/link-local) sebelum disimpan **dan** sebelum dikirim.
- Security headers: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, CSP.
- Detail error upstream GoBiz dicatat di log, tidak ditampilkan mentah ke browser.

---

## Struktur

```
├── bin/                 # migrate.php, cron.php, refresh-gobiz-version.php
├── config/app.php       # endpoint, TTL, proxy, cache, QR provider
├── design-system/       # MASTER.md hasil ui-ux-pro-max
├── public/              # index.php + assets (Alpine.js lokal)
├── src/
│   ├── App.php          # composition root + routes
│   ├── Controller/      # web + API
│   ├── Database/        # SQLite PDO + migrations
│   ├── Domain/          # Tenant, Payment, GopaySession, enums
│   ├── Http/            # Request, Response, Router, HTTP client
│   ├── Repository/      # akses data
│   ├── Service/         # QRIS, GoBiz auth, session, payment, webhook, rate limit
│   ├── Support/         # env, config, helper (SVG icon, UUID, format)
│   └── View/            # renderer + templates
└── tests/               # PHPUnit: unit + integrasi + fungsional + keamanan
```

---

## Test

```bash
composer test
```

Mencakup CRC16/EMVCo, repository & migrasi, alur API (klaim anti-dobel, webhook +
signature, refresh token, expiry), kontrak payload GoBiz, dan pemeriksaan keamanan.
HTTP client di-fake agar test tidak menyentuh GoPay sungguhan.

---

## Lisensi & disclaimer

MIT. Dibangun oleh **Wahidin Solutions Hub**. Project tidak resmi dan tidak
berafiliasi dengan PT GoTo Gojek Tokopedia Tbk. Risiko penggunaan ditanggung pengguna.
