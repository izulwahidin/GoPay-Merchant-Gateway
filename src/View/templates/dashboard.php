<?php /** @var \GopayGateway\Domain\Tenant $tenant */ ?>
<section class="page-head">
    <div>
        <span class="eyebrow">Ringkasan</span>
        <h1>Dashboard</h1>
        <p class="muted">Tenant <?= e($tenant->name) ?></p>
    </div>
    <a class="button small" href="/dashboard/settings"><?= icon('settings') ?> Pengaturan</a>
</section>

<section class="stats">
    <div class="stat"><span><?= icon('shield') ?> Sesi GoPay</span><strong><?= e($tokenLabel ?? 'Belum login') ?></strong></div>
    <div class="stat"><span><?= icon('check-circle') ?> QRIS Lunas</span><strong><?= number_format((int) ($paidCount ?? 0)) ?></strong></div>
    <div class="stat"><span><?= icon('chart') ?> Total Diterima</span><strong><?= money_idr((int) ($paidTotal ?? 0)) ?></strong></div>
    <div class="stat"><span><?= icon('webhook') ?> Webhook</span><strong><?= $tenant->hasWebhook() ? 'Aktif' : 'Nonaktif' ?></strong></div>
</section>

<section class="card" x-data="{ copied: false, refreshing: false }">
    <h2><?= icon('key') ?> Kredensial API</h2>
    <label for="api-key-mask">API Key</label>
    <div class="copy-row">
        <input id="api-key-mask" type="text" readonly value="<?= e($tenant->apiKeyPrefix) ?>••••••••••••">
        <button type="button" class="button small" @click="gopay.copy('#api-key-mask').then(ok => copied = ok)">
            <?= icon('copy') ?> <span x-text="copied ? 'Tersalin' : 'Salin'"></span>
        </button>
    </div>
    <p class="muted">Gunakan sebagai header <code>X-Api-Key</code> atau query <code>?api_key=</code>. Rotasi kunci di halaman Pengaturan.</p>
    <?php if (empty($hasSession)): ?>
        <div class="alert alert-warning" role="status"><?= icon('clock') ?> <span>Sesi GoPay belum ada. <a href="/login">Login OTP sekarang</a> sebelum membuat QRIS.</span></div>
    <?php else: ?>
        <form method="post" action="/dashboard/session/refresh" class="inline" @submit="refreshing = true">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button class="button ghost small" type="submit" :disabled="refreshing">
                <?= icon('refresh') ?> <span x-text="refreshing ? 'Menyegarkan...' : 'Segarkan Token'"></span>
            </button>
        </form>
    <?php endif; ?>
</section>

<section class="card">
    <h2><?= icon('arrow') ?> Contoh Request</h2>
    <pre><code>curl "<?= e($baseUrl ?? '') ?>/create-qris?amount=25000" \
  -H "X-Api-Key: API_KEY_ANDA"

curl "<?= e($baseUrl ?? '') ?>/check-payment?amount=25000&amp;trx_id=TRX-XXXX" \
  -H "X-Api-Key: API_KEY_ANDA"</code></pre>
</section>
