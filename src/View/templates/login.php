<section class="card narrow" x-data="{ sending: false }">
    <span class="eyebrow">Autentikasi</span>
    <h1>Login OTP GoBiz</h1>
    <p class="muted">Masukkan nomor HP yang terdaftar di akun GoBiz / GoFood Merchant.</p>

    <?php if (!empty($error)): ?>
        <div class="alert alert-error" role="alert"><?= icon('x-circle') ?> <span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" action="/login/request" @submit="sending = true">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <label for="phone">Nomor HP</label>
        <input id="phone" name="phone" required inputmode="tel" autocomplete="tel" placeholder="08xxxxxxxxxx"
               value="<?= e($phone ?? '') ?>" aria-describedby="phone-hint"
               @blur="$el.value = gopay.phone($el.value)">
        <small id="phone-hint">Format 08…, 62…, atau +62… dinormalisasi otomatis. Tempel/paste diperbolehkan.</small>
        <button class="button" type="submit" :disabled="sending">
            <?= icon('arrow') ?> <span x-text="sending ? 'Mengirim OTP...' : 'Kirim Kode OTP'"></span>
        </button>
    </form>
    <p class="muted">Belum punya tenant? <a href="/register">Daftar dulu</a>.</p>
</section>
