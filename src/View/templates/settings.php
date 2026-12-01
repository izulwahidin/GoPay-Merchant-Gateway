<?php /** @var \GopayGateway\Domain\Tenant $tenant */
$secret = (string) ($tenant->webhookSecret ?? '');
$ttlMinutes = (int) round(($tenant->qrisTtlSeconds ?? 300) / 60);
?>
<section class="page-head">
    <div>
        <span class="eyebrow">Tenant</span>
        <h1>Pengaturan</h1>
        <p class="muted">Semua konfigurasi tenant dikelola dari halaman ini.</p>
    </div>
    <a class="button ghost small" href="/dashboard"><?= icon('arrow') ?> Kembali</a>
</section>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error error-summary" role="alert" tabindex="-1" x-data x-init="$el.focus()">
        <div><?= icon('x-circle') ?> <h2>Ada kesalahan pada formulir</h2></div>
        <ul><?php foreach ($errors as $field => $message): ?><li><a href="#<?= e($field) ?>"><?= e($message) ?></a></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<section class="card" x-data="{ saving: false }">
    <h2><?= icon('qr') ?> Konfigurasi GoPay &amp; QRIS</h2>
    <form method="post" action="/dashboard/settings" @submit="saving = true">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <label for="name">Nama tenant</label>
        <input id="name" name="name" required value="<?= e($tenant->name) ?>">

        <?php if (isset($qrisIsStatic) && !$qrisIsStatic): ?>
            <div class="alert alert-error" role="alert">
                <?= icon('x-circle') ?> <span>QRIS tersimpan saat ini bukan QRIS statis. Generate QRIS dinamis akan ditolak e-money. Ganti dengan QRIS statis dari aplikasi GoBiz.</span>
            </div>
        <?php endif; ?>
        <label for="qris_static">QRIS Statis Merchant</label>
        <textarea id="qris_static" name="qris_static" rows="4" required
                  <?= isset($errors['qris_static']) ? 'aria-invalid="true" aria-describedby="err-qris"' : '' ?>><?= e($tenant->qrisStatic) ?></textarea>
        <?php if (isset($errors['qris_static'])): ?>
            <small id="err-qris" class="error-text"><?= e($errors['qris_static']) ?></small>
        <?php else: ?>
            <small>Hanya QRIS statis (tag 01 = 11) yang diterima. QRIS dinamis akan ditolak.</small>
        <?php endif; ?>

        <label for="merchant_id">Merchant ID GoPay</label>
        <input id="merchant_id" name="merchant_id" value="<?= e($tenant->merchantId) ?>">

        <label for="qris_ttl_minutes">Masa berlaku QRIS (menit)</label>
        <input id="qris_ttl_minutes" name="qris_ttl_minutes" type="number" min="1" max="60" step="1"
               value="<?= e($ttlMinutes) ?>" <?= isset($errors['qris_ttl_minutes']) ? 'aria-invalid="true" aria-describedby="err-ttl"' : '' ?>>
        <?php if (isset($errors['qris_ttl_minutes'])): ?>
            <small id="err-ttl" class="error-text"><?= e($errors['qris_ttl_minutes']) ?></small>
        <?php else: ?>
            <small>1–60 menit. Kosongkan untuk memakai batas bawaan server (5 menit).</small>
        <?php endif; ?>

        <button class="button" type="submit" :disabled="saving">
            <?= icon('check') ?> <span x-text="saving ? 'Menyimpan...' : 'Simpan Konfigurasi'"></span>
        </button>
    </form>
</section>

<section class="card" x-data="{ secret: <?= e(json_encode($secret, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>, visible: false, testing: false }">
    <h2><?= icon('webhook') ?> Webhook</h2>
    <form method="post" action="/dashboard/webhooks/save"
          @submit="testing = !!($event.submitter && $event.submitter.getAttribute('formaction'))">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <label for="webhook_url">URL Webhook</label>
        <input id="webhook_url" name="webhook_url" type="url" placeholder="https://domain.com/webhook/gopay"
               value="<?= e($tenant->webhookUrl ?? '') ?>" aria-describedby="webhook-hint">
        <small id="webhook-hint">Event: <code>payment.paid</code>, <code>payment.expired</code>, <code>webhook.test</code>.</small>

        <label for="webhook_secret">Secret Webhook</label>
        <div class="copy-row">
            <input id="webhook_secret" name="webhook_secret" :type="visible ? 'text' : 'password'" x-model="secret"
                   placeholder="Minimal 16 karakter" autocomplete="off">
            <button type="button" class="button small ghost" @click="visible = !visible" :aria-label="visible ? 'Sembunyikan secret' : 'Tampilkan secret'">
                <?= icon('shield') ?> <span x-text="visible ? 'Sembunyikan' : 'Tampilkan'"></span>
            </button>
            <button type="button" class="button small ghost" @click="secret = gopay.secret(32)">
                <?= icon('refresh') ?> Generate
            </button>
        </div>
        <small>Header <code>X-Gopay-Signature: sha256=&lt;HMAC-SHA256(body, secret)&gt;</code>.</small>

        <label class="checkbox">
            <input type="checkbox" name="webhook_enabled" value="1" <?= $tenant->webhookEnabled ? 'checked' : '' ?>>
            Aktifkan pengiriman webhook
        </label>

        <button class="button" type="submit"><?= icon('check') ?> Simpan Webhook</button>
        <button class="button ghost" type="submit" formaction="/dashboard/webhooks/test" :disabled="testing">
            <?= icon('webhook') ?> <span x-text="testing ? 'Mengirim...' : 'Kirim Test'"></span>
        </button>
    </form>
</section>

<section class="card">
    <h2><?= icon('key') ?> API Key</h2>
    <p class="muted">Rotasi akan membatalkan API key lama. Perbarui aplikasi Anda setelah rotasi.</p>
    <?php if (!empty($rotatedKey)): ?>
        <div class="alert alert-success" role="status"><?= icon('check-circle') ?> <span>API key baru: <code><?= e($rotatedKey) ?></code> &mdash; salin sekarang.</span></div>
    <?php endif; ?>
    <form method="post" action="/dashboard/api-key/rotate">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <button class="button danger" type="submit"><?= icon('refresh') ?> Rotasi API Key</button>
    </form>
</section>

<section class="card">
    <h2><?= icon('shield') ?> Sesi GoPay</h2>
    <p class="muted">Jika token bermasalah, putuskan sesi lalu login OTP ulang.</p>
    <form method="post" action="/dashboard/session/disconnect">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <button class="button ghost" type="submit"><?= icon('logout') ?> Putuskan Sesi GoPay</button>
    </form>
</section>
