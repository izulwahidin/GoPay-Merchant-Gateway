# Wahidin Solutions Hub · GoPay Merchant Gateway

> Gateway GoPay Merchant self-hosted berbasis **PHP + SQLite**, hasil porting dari
> [gopay-api-gateaway](https://github.com/ahmadzakiyox/gopay-api-gateaway) (Node.js)
> dengan tiga penyesuaian utama: **login OTP via web**, **webhook**, dan **multi-tenant**.

**Demo live:** [pay.wahidin.my.id](https://pay.wahidin.my.id/)

---

## Fitur

- **Login OTP berbasis web** — permintaan & verifikasi OTP GoBiz lewat browser; token di-refresh otomatis.
- **QRIS dinamis EMVCo** — parser TLV + CRC16, halaman checkout dengan countdown, cek manual, auto-poll 8 detik. QR kedaluwarsa tidak lagi menampilkan gambar yang bisa dipindai, dan `check-payment` menolak klaim dengan `trx_id` QR mati.
- **Webhook** — `payment.paid`, `payment.expired`, `webhook.test`; HMAC-SHA256, antrean, retry, dan UI monitoring.
- **Multi-tenant** — setiap tenant punya API key, QRIS statis, merchant ID, sesi GoPay, URL + secret webhook sendiri.
- **Dokumentasi API** — halaman `/docs` berisi endpoint, contoh curl, dan cara verifikasi webhook.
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
git clone https://github.com/izulwahidin/GoPay-Merchant-Gateway.git
cd GoPay-Merchant-Gateway
composer install
cp .env.example .env
php bin/migrate.php          # opsional: migrasi juga jalan otomatis saat request pertama
```

### 2. Konfigurasi `.env` (minimal)

```dotenv
DB_PATH=data/gateway.sqlite
APP_BASE_URL=https://gopay.domainkamu.com   # opsional; auto-detect jika kosong
APP_TIMEZONE=Asia/Jakarta
```

Jika di belakang reverse proxy dan ingin header `X-Forwarded-*` dipercaya:

```dotenv
TRUSTED_PROXIES=127.0.0.1,10.0.0.5
```

### 3. Jalankan

Development:

```bash
php -S 127.0.0.1:8000 -t public
```

Buka `http://127.0.0.1:8000`. Dokumentasi integrasi ada di `/docs`.

Produksi: **document root wajib `public/`**, bukan root repository. File DB, `.env`,
dan cache berada di luar document root. Aplikasi juga menolak `DB_PATH` yang
mengarah ke dalam `public/`.

- Nginx: salin [`deploy/nginx.conf.example`](deploy/nginx.conf.example) ke
  `/etc/nginx/sites-available/`, lalu sesuaikan `root`, `server_name`, dan socket PHP-FPM.
  Konfigurasi ini sudah menolak akses ke `data/`, `vendor/`, dotfile, dan berkas
  `.sqlite|.env|.log|.sql|.bak`, serta mengirim security headers.
- Apache: `.htaccess` di `public/` sudah melakukan hal yang sama (`Options -Indexes`,
  deny rule, security headers).

Contoh minimal Nginx (lihat file contoh untuk versi lengkap):

```nginx
root /var/www/GoPay-Merchant-Gateway/public;
index index.php;

location ~ /\.(?!well-known)                       { deny all; }
location ~* ^/(data|vendor|config|src|tests)/      { deny all; }
location ~* \.(sqlite|env|log|sql|bak)$           { deny all; }
location / { try_files $uri $uri/ /index.php?$query_string; }
location ~ \.php$ {
    include snippets/fastcgi-php.conf;
    fastcgi_pass unix:/run/php/php8.3-fpm.sock;
}
```

> Shared hosting yang document root-nya **tidak bisa** diarahkan ke `public/`:
> unzip seluruh repo ke root domain lalu pakai `.htaccess` di root repo. File ini
> memetakan semua request ke `public/` sekaligus menolak akses langsung ke `data/`,
> `vendor/`, `.env`, dan file sensitif lainnya. Pastikan `AllowOverride` mengizinkan
> `FileInfo`/`Options` dan mod_rewrite aktif.

Jalankan juga `chmod 600 .env` setelah membuatnya.

### 4. Cron (wajib untuk webhook & expiry)

```bash
# crontab -e  — tiap 5 menit
*/5 * * * * cd /path/ke/gopay-merchant-gateway-php && php bin/cron.php >> data/cron.log 2>&1
```

Cron menyegarkan token yang hampir expired, **memverifikasi pembayaran pending**
(termasuk yang baru saja expired), menandai QRIS kedaluwarsa, mengirim antrean
webhook, serta membersihkan log/claim/rate-limit lama.

> Nominal `gross_amount` dari API mutasi GoPay dalam **minor units (sen)**;
> aplikasi membagi dengan `gopay_amount_divisor` (default `100`) di `config/app.php`.

### 5. Alur pertama kali

1. Buka `/register` → isi nama tenant, nomor HP GoBiz, dan **QRIS statis** (tag 01 = 11). QRIS dinamis (tag 01 = 12) ditolak dengan error di field. **Simpan API key** (tampil sekali).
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
| `/create-qris?amount=25000` | GET/POST | Buat QRIS dinamis (masa berlaku diatur per tenant, default 5 menit) |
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

- Method `POST`, body JSON mentah, **redirect dinonaktifkan** (anti-SSRF lanjutan)
- Header: `X-Gopay-Event`, `X-Gopay-Delivery`, `X-Gopay-Timestamp`,
  `X-Gopay-Signature: sha256=<HMAC-SHA256(timestamp + "." + body, secret)>`
- Event: `payment.paid`, `payment.expired`, `webhook.test`
- Retry: 5 attempt — 1m, 5m, 15m, 1 jam. Status antrean: `/dashboard/webhooks`
- Tombol **Kirim Test** mengirim `webhook.test` langsung
- Secret yang dirotasi otomatis dipakai ulang untuk antrean yang masih `PENDING`

Verifikasi penerima (wajib cek timestamp & deduplikasi `X-Gopay-Delivery`):

```php
$body      = file_get_contents('php://input');
$timestamp = $_SERVER['HTTP_X_GOPAY_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_X_GOPAY_SIGNATURE'] ?? '';
$delivery  = $_SERVER['HTTP_X_GOPAY_DELIVERY'] ?? '';

if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
    http_response_code(401);
    exit; // tolak replay
}
$expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, SECRET);
if (!hash_equals($expected, $signature)) {
    http_response_code(401);
    exit;
}
// Simpan $delivery sebagai idempotency key sebelum memproses event.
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

- CSRF token di semua form web; cookie `HttpOnly` + `SameSite=Lax` + `Secure`
  (juga saat di belakang proxy tepercaya); session di-regenerate saat login.
- API key disimpan sebagai SHA-256; hanya ditampilkan sekali saat dibuat/dirotasi.
  Utamakan header `X-Api-Key` daripada query string agar tidak masuk access log.
- Rate limit: OTP request/verify, registrasi, dan pengecekan status QR publik.
- Webhook URL divalidasi (skema, port, kredensial, IP private/loopback/link-local)
  sebelum disimpan **dan** sebelum dikirim; redirect webhook dinonaktifkan.
- Tanda tangan webhook memasukkan timestamp (anti-replay) + `X-Gopay-Delivery`
  sebagai idempotency key.
- DB SQLite dan cache dibuat dengan permission `0600`; `DB_PATH` di dalam `public/`
  ditolak aplikasi. Akses langsung ke file sensitif diblokir di `.htaccess`/Nginx.
- Header `X-Forwarded-*` hanya dipercaya dari `TRUSTED_PROXIES`; Host divalidasi.
- Security headers: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`, CSP. CSP mengizinkan `'unsafe-eval'` karena Alpine.js
  mengevaluasi ekspresi `x-data`/`x-on` — ini wajib agar timer & status QR berjalan.
- Detail error upstream GoBiz dicatat di log, tidak ditampilkan mentah ke browser.

Catatan residual: HMAC webhook tidak mengenal *nonce* selain delivery ID — penerima
tetap wajib menyimpan ID yang sudah diproses. Validasi IP terjadi sebelum kirim;
DNS rebinding masih secara teoretis memungkinkan, tetapi redirect dinonaktifkan dan
validasi diulang saat pengiriman. Batasi juga `post_max_size`/`client_max_body_size`.

---

## Struktur

```
├── bin/                 # migrate.php, cron.php, refresh-gobiz-version.php
├── config/app.php       # endpoint, TTL, proxy, cache, QR provider
├── deploy/              # contoh konfigurasi Nginx + deny rules
├── design-system/       # MASTER.md hasil ui-ux-pro-max
├── public/              # index.php, .htaccess, assets (Alpine.js lokal)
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
signature + timestamp, refresh token, expiry), kontrak payload GoBiz, dan pemeriksaan
keamanan (rate limit, SSRF, host header, permission DB, security headers).
HTTP client di-fake agar test tidak menyentuh GoPay sungguhan.

Terakhir diverifikasi: **60 tests, 214 assertions — OK** (PHP 8.5.4).

---

## Lisensi & disclaimer

MIT. Dibangun oleh **Wahidin Solutions Hub**. Project tidak resmi dan tidak
berafiliasi dengan PT GoTo Gojek Tokopedia Tbk. Risiko penggunaan ditanggung pengguna.
