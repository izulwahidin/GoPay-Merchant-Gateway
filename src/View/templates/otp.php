<section class="card narrow" x-data="{ sending: false }">
    <span class="eyebrow">Verifikasi</span>
    <h1>Masukkan Kode OTP</h1>
    <p class="muted">Kode OTP dikirim ke <?= e($maskedPhone ?? '') ?> melalui <?= e($channel ?? 'SMS') ?>. Berlaku <?= (int) ($duration ?? 720) ?> detik.</p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert" tabindex="-1" x-data x-init="$el.focus()">
            <?= icon('x-circle') ?> <span><?= e($error) ?></span>
        </div>
    <?php endif; ?>

    <form method="post" action="/login/verify" @submit="sending = true">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="otp_request_id" value="<?= (int) ($otpRequestId ?? 0) ?>">
        <label for="otp">Kode OTP (<?= (int) ($length ?? 4) ?> digit)</label>
        <input id="otp" name="otp" required inputmode="numeric" autocomplete="one-time-code"
               maxlength="8" pattern="[0-9]+" autofocus aria-describedby="otp-hint">
        <small id="otp-hint">Anda dapat menempel kode dari aplikasi pesan.</small>
        <button class="button" type="submit" :disabled="sending">
            <?= icon('check') ?> <span x-text="sending ? 'Memverifikasi...' : 'Verifikasi & Masuk'"></span>
        </button>
    </form>
    <p class="muted"><a href="/login">Kirim ulang OTP</a></p>
</section>
