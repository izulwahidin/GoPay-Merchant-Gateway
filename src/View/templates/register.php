<?php if (!empty($createdKey)): ?>
    <section class="card narrow" x-data="{ copied: false }">
        <span class="eyebrow">Tenant aktif</span>
        <h1>Tenant berhasil dibuat</h1>
        <div class="alert alert-success" role="status"><?= icon('check-circle') ?> <span>Salin API key sekarang. Kunci hanya ditampilkan sekali.</span></div>
        <label for="api-key-value">API Key</label>
        <div class="copy-row">
            <input id="api-key-value" type="text" readonly value="<?= e($createdKey) ?>">
            <button type="button" class="button small" @click="gopay.copy('#api-key-value').then(ok => { copied = ok })">
                <?= icon('copy') ?> <span x-text="copied ? 'Tersalin' : 'Salin'"></span>
            </button>
        </div>
        <p class="muted">Langkah berikutnya: <a href="/login">login OTP dengan nomor GoBiz yang terdaftar</a>.</p>
    </section>
<?php else: ?>
    <section class="card narrow" x-data="{ sending: false }">
        <span class="eyebrow">Multi-tenant</span>
        <h1>Daftar Tenant</h1>
        <p class="muted">Setiap tenant mendapat API key, sesi GoPay, QRIS, dan webhook sendiri.</p>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error error-summary" role="alert" tabindex="-1" x-data x-init="$el.focus()">
                <div><?= icon('x-circle') ?> <h2>Ada kesalahan pada formulir</h2></div>
                <ul><?php foreach ($errors as $field => $message): ?>
                    <li><a href="#<?= e($field) ?>"><?= e($message) ?></a></li>
                <?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form method="post" action="/register" @submit="sending = true">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <label for="name">Nama tenant</label>
            <input id="name" name="name" required maxlength="100" autocomplete="organization"
                   value="<?= e($old['name'] ?? '') ?>"
                   <?= isset($errors['name']) ? 'aria-invalid="true" aria-describedby="err-name"' : '' ?>>
            <?php if (isset($errors['name'])): ?><small id="err-name"><?= e($errors['name']) ?></small><?php endif; ?>

            <label for="phone">Nomor HP GoBiz</label>
            <input id="phone" name="phone" required inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx"
                   value="<?= e($old['phone'] ?? '') ?>"
                   @blur="$el.value = gopay.phone($el.value)"
                   <?= isset($errors['phone']) ? 'aria-invalid="true" aria-describedby="err-phone"' : '' ?>>
            <small id="err-phone">Format 08…, 62…, atau +62… dinormalisasi otomatis. Dipakai untuk permintaan OTP.</small>

            <label for="qris_static">QRIS Statis Merchant</label>
            <textarea id="qris_static" name="qris_static" required rows="4" placeholder="00020101021126...6304XXXX"
                      <?= isset($errors['qris_static']) ? 'aria-invalid="true" aria-describedby="err-qris"' : '' ?>><?= e($old['qris_static'] ?? '') ?></textarea>
            <small id="err-qris">Salin kode QRIS statis dari aplikasi GoBiz.</small>

            <label for="merchant_id">Merchant ID (opsional)</label>
            <input id="merchant_id" name="merchant_id" value="<?= e($old['merchant_id'] ?? '') ?>" placeholder="Kosongkan jika tidak tahu">

            <button class="button" type="submit" :disabled="sending">
                <?= icon('arrow') ?> <span x-text="sending ? 'Membuat tenant...' : 'Buat Tenant'"></span>
            </button>
        </form>
    </section>
<?php endif; ?>
