<section class="page-head">
    <div>
        <span class="eyebrow">Integrasi</span>
        <h1>Dokumentasi API</h1>
        <p class="muted">Panduan singkat untuk memakai gateway dari aplikasi Anda.</p>
    </div>
    <a class="button ghost small" href="/dashboard/settings"><?= icon('key') ?> API Key Saya</a>
</section>

<section class="card">
    <h2><?= icon('key') ?> Autentikasi</h2>
    <p class="muted">Semua endpoint dilindungi API key tenant. Gunakan header (direkomendasikan) atau query parameter.</p>
    <pre><code>X-Api-Key: gpay_xxxxxxxxxxxx

--atau--

?api_key=gpay_xxxxxxxxxxxx</code></pre>
    <p class="muted">API key bisa dilihat/dirotasi di <a href="/dashboard/settings">Pengaturan</a>. Jangan simpan di frontend.</p>
</section>

<section class="card">
    <h2><?= icon('qr') ?> Endpoint</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Method</th><th>Endpoint</th><th>Keterangan</th></tr></thead>
            <tbody>
                <tr><td>GET</td><td><code>/health</code></td><td>Health check (publik)</td></tr>
                <tr><td>GET</td><td><code>/token-status</code></td><td>Status sesi GoPay tenant</td></tr>
                <tr><td>GET/POST</td><td><code>/create-qris</code></td><td>Buat QRIS dinamis, berlaku sesuai pengaturan tenant (default 5 menit)</td></tr>
                <tr><td>GET</td><td><code>/qr/{qris_id}</code></td><td>Halaman checkout pembeli</td></tr>
                <tr><td>GET</td><td><code>/api/qr-status/{qris_id}</code></td><td>Status publik (tanpa API key)</td></tr>
                <tr><td>GET/POST</td><td><code>/check-payment</code></td><td>Cek pembayaran server-to-server</td></tr>
                <tr><td>GET</td><td><code>/transactions</code></td><td>Riwayat mutasi</td></tr>
                <tr><td>GET</td><td><code>/transactions/all</code></td><td>Mutasi bulan berjalan</td></tr>
                <tr><td>GET</td><td><code>/api/logs</code></td><td>Log aktivitas tenant</td></tr>
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2><?= icon('arrow') ?> Contoh: buat QRIS</h2>
    <pre><code>curl "<?= e($baseUrl ?? '') ?>/create-qris?amount=25000" \
  -H "X-Api-Key: API_KEY_ANDA"</code></pre>
    <pre><code>{
  "success": true,
  "data": {
    "qris_id": "abc123xyz",
    "trx_id": "TRX-A3F8K2M9",
    "qris_url": "https://domain/qr/abc123xyz",
    "qris_code": "000201010212...6304XXXX",
    "amount": 25000,
    "expires_at": "2026-11-30T12:00:00+00:00"
  }
}</code></pre>
    <p class="muted">Bagikan <code>qris_url</code> ke pembeli. Simpan <code>trx_id</code> untuk scope klaim pembayaran.</p>
</section>

<section class="card">
    <h2><?= icon('check') ?> Contoh: cek pembayaran</h2>
    <pre><code>curl "<?= e($baseUrl ?? '') ?>/check-payment?amount=25000&amp;trx_id=TRX-A3F8K2M9" \
  -H "X-Api-Key: API_KEY_ANDA"</code></pre>
    <pre><code>{
  "success": true,
  "paid": true,
  "transaction": {
    "transaction_id": "gopay-internal-id",
    "order_id": "QRIS-...",
    "amount": 25000,
    "payer_issuer": "DANA",
    "payment_type": "QRIS",
    "transaction_time": "2026-11-30T19:00:00+07:00"
  }
}</code></pre>
    <p class="muted">Satu transaksi GoPay hanya bisa diklaim sekali per tenant. Nominal dari GoPay dalam satuan sen otomatis dikonversi ke Rupiah.</p>
</section>

<section class="card">
    <h2><?= icon('webhook') ?> Webhook</h2>
    <p class="muted">Atur URL, secret, dan toggle di <a href="/dashboard/settings">Pengaturan</a>. Event: <code>payment.paid</code>, <code>payment.expired</code>, <code>webhook.test</code>.</p>
    <pre><code>POST /webhook/gopay
X-Gopay-Event: payment.paid
X-Gopay-Delivery: 42
X-Gopay-Timestamp: 1796030000
X-Gopay-Signature: sha256=&lt;HMAC-SHA256(timestamp + "." + body, secret)&gt;

{ "event": "payment.paid", "qris_id": "...", "amount": 25000, "transaction": { ... } }</code></pre>
    <pre><code>$body = file_get_contents('php://input');
$ts = $_SERVER['HTTP_X_GOPAY_TIMESTAMP'] ?? '';
$sig = $_SERVER['HTTP_X_GOPAY_SIGNATURE'] ?? '';
if (!ctype_digit($ts) || abs(time() - (int) $ts) &gt; 300) { http_response_code(401); exit; }
$expected = 'sha256=' . hash_hmac('sha256', $ts . '.' . $body, SECRET);
if (!hash_equals($expected, $sig)) { http_response_code(401); exit; }
// Simpan X-Gopay-Delivery sebagai idempotency key.</code></pre>
</section>

<section class="card">
    <h2><?= icon('shield') ?> Catatan penting</h2>
    <ul>
        <li>QRIS sumber <strong>harus statis</strong> dari aplikasi GoBiz (tag 01 = 11). QRIS dinamis ditolak saat disimpan.</li>
        <li>Masa berlaku QRIS dinamis diatur per tenant di Pengaturan (1–60 menit, default 5 menit); setelah itu gambar tidak lagi ditampilkan dan klaim ditolak.</li>
        <li>Endpoint publik <code>/api/qr-status/{id}</code> dibatasi 30 request/menit per IP.</li>
        <li>Token GoPay di-refresh otomatis; cron disarankan tiap 5 menit untuk verifikasi pembayaran &amp; webhook.</li>
    </ul>
</section>
