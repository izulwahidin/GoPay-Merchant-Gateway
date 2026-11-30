<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(asset('assets/app.css')) ?>">
</head>
<body x-data="{ navOpen: false }">
<header class="topbar">
    <a class="brand" href="/">
        <span class="brand-mark">WS</span>
        <span>Wahidin Solutions Hub <small>GoPay Gateway</small></span>
    </a>
    <button class="nav-toggle" type="button" aria-label="Buka menu navigasi" aria-controls="main-nav"
            :aria-expanded="navOpen.toString()" @click="navOpen = !navOpen">
        <?= icon('menu') ?>
    </button>
    <nav id="main-nav" :data-open="navOpen ? 'true' : 'false'">
        <a href="/docs"><?= icon('list') ?> Dokumentasi API</a>
        <?php if (!empty($tenant)): ?>
            <a href="/dashboard"><?= icon('chart') ?> Dashboard</a>
            <a href="/dashboard/payments"><?= icon('list') ?> Pembayaran</a>
            <a href="/dashboard/settings"><?= icon('settings') ?> Pengaturan</a>
            <a href="/dashboard/webhooks"><?= icon('webhook') ?> Webhook</a>
            <a href="/dashboard/logs"><?= icon('shield') ?> Log</a>
            <form method="post" action="/logout" class="inline">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <button class="link-button" type="submit"><?= icon('logout') ?> Keluar (<?= e($tenant->name) ?>)</button>
            </form>
        <?php else: ?>
            <a href="/login"><?= icon('key') ?> Login OTP</a>
            <a href="/register" class="button small"><?= icon('arrow') ?> Daftar Tenant</a>
        <?php endif; ?>
    </nav>
</header>

<main class="container">
    <?php if (!empty($flash['success'])): ?>
        <div class="alert alert-success" role="status"><?= icon('check-circle') ?> <span><?= e($flash['success']) ?></span></div>
    <?php endif; ?>
    <?php if (!empty($flash['error'])): ?>
        <div class="alert alert-error" role="alert"><?= icon('x-circle') ?> <span><?= e($flash['error']) ?></span></div>
    <?php endif; ?>
    <?= $content ?>
</main>

<footer class="footer">
    <span><strong>Wahidin Solutions Hub</strong> &mdash; GoPay Merchant Gateway self-hosted, multi-tenant.</span>
    <span>Dibangun untuk kebutuhan pembayaran merchant yang mandiri &amp; aman.</span>
    <span>Project tidak resmi / tidak berafiliasi dengan GoTo Gojek Tokopedia.</span>
</footer>
<script src="<?= e(asset('assets/app.js')) ?>" defer></script>
<script src="<?= e(asset('assets/alpine.min.js')) ?>" defer></script>
</body>
</html>
