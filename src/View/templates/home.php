<section class="hero">
    <span class="eyebrow">Wahidin Solutions Hub · Self-hosted payment gateway</span>
    <h1>Gateway GoPay Merchant<br>berbasis PHP &amp; SQLite</h1>
    <p>Dibangun oleh <strong>Wahidin Solutions Hub</strong>. Login OTP lewat browser, generate QRIS dinamis EMVCo, terima notifikasi webhook, dan kelola banyak tenant dari satu dashboard.</p>
    <div class="actions">
        <?php if (!empty($tenant)): ?>
            <a class="button" href="/dashboard"><?= icon('arrow') ?> Buka Dashboard</a>
        <?php else: ?>
            <a class="button" href="/register"><?= icon('arrow') ?> Daftar Tenant Baru</a>
            <a class="button ghost" href="/login"><?= icon('key') ?> Login OTP</a>
        <?php endif; ?>
    </div>
</section>

<section class="grid">
    <article class="card">
        <span class="eyebrow">01 / Akses</span>
        <h3><?= icon('shield') ?> Login OTP di Browser</h3>
        <p class="muted">Registrasi tenant menyimpan API key dan konfigurasi QRIS. Login OTP GoBiz dilakukan langsung di browser; kode OTP tidak disimpan permanen.</p>
    </article>
    <article class="card">
        <span class="eyebrow">02 / Pembayaran</span>
        <h3><?= icon('qr') ?> QRIS Dinamis EMVCo</h3>
        <p class="muted">Generate QRIS nominal custom dari QRIS statis merchant dengan parser TLV dan CRC16. Halaman checkout punya countdown serta cek status manual/otomatis.</p>
    </article>
    <article class="card">
        <span class="eyebrow">03 / Integrasi</span>
        <h3><?= icon('webhook') ?> Webhook &amp; Multi-tenant</h3>
        <p class="muted">Tiap tenant punya API key, sesi token, URL dan secret webhook sendiri. Event <code>payment.paid</code> dan <code>payment.expired</code> ditandatangani HMAC-SHA256.</p>
    </article>
</section>
