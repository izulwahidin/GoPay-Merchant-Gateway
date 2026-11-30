<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>Pembayaran QRIS &mdash; <?= e($formattedAmount) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --bg:#0f172a; --card:#222735; --line:#334155; --ink:#f8fafc; --muted:#94a3b8;
                --gold:#f59e0b; --violet:#8b5cf6; --green:#22c55e; --red:#ef4444; }
        * { box-sizing:border-box; margin:0; padding:0; }
        body { background:var(--bg); color:var(--ink); font-family:'IBM Plex Sans',system-ui,sans-serif;
               display:flex; align-items:center; justify-content:center; min-height:100vh; padding:16px; }
        .card { background:var(--card); border:1px solid var(--line); border-radius:20px; width:100%; max-width:420px;
                padding:28px 24px; box-shadow:0 20px 25px -8px rgba(0,0,0,.55); text-align:center; }
        .badge-qris { display:inline-flex; align-items:center; gap:8px; background:rgba(139,92,246,.15); color:#c4b5fd;
                      font-weight:600; font-size:13px; padding:6px 14px; border-radius:20px;
                      border:1px solid rgba(139,92,246,.35); margin-bottom:16px; }
        .amount-title { font-size:14px; color:var(--muted); }
        .amount-value { font-size:30px; font-weight:700; color:var(--gold); letter-spacing:-.02em; margin:4px 0 20px; }
        .qr-wrapper { background:#fff; padding:14px; border-radius:16px; display:inline-block;
                      box-shadow:0 10px 20px -6px rgba(0,0,0,.4); margin-bottom:20px; }
        .qr-wrapper img { display:block; width:240px; height:240px; border-radius:8px; }
        .qr-closed { background:#fff; padding:16px; border-radius:16px; display:inline-flex; flex-direction:column; align-items:center; justify-content:center; gap:10px; width:268px; height:268px; color:#475569; font-weight:600; font-size:14px; margin-bottom:20px; }
        .qr-closed .icon { width:36px; height:36px; color:#94a3b8; }
        .timer-box { font-size:14px; color:#cbd5e1; background:var(--bg); padding:10px 16px; border-radius:12px;
                     border:1px solid var(--line); margin-bottom:16px; display:flex; justify-content:space-between; align-items:center; }
        .timer-val { font-weight:700; color:var(--gold); font-family:ui-monospace,monospace; font-size:17px; }
        .status-badge { display:flex; align-items:center; justify-content:center; gap:8px; font-weight:600; font-size:14px;
                        padding:12px; border-radius:12px; margin-bottom:16px; min-height:48px; transition:background 200ms,color 200ms; }
        .status-pending { background:rgba(245,158,11,.13); color:#fcd34d; border:1px solid rgba(245,158,11,.35); }
        .status-paid { background:rgba(34,197,94,.13); color:#86efac; border:1px solid rgba(34,197,94,.35); }
        .status-expired { background:rgba(239,68,68,.13); color:#fca5a5; border:1px solid rgba(239,68,68,.35); }
        .btn-check { width:100%; min-height:48px; background:var(--gold); color:#0f172a; border:0; border-radius:12px;
                     font:600 15px 'IBM Plex Sans',sans-serif; display:flex; align-items:center; justify-content:center; gap:8px;
                     transition:background 200ms,transform 200ms; }
        .btn-check:hover:not(:disabled) { background:var(--gold); filter:brightness(1.08); transform:translateY(-1px); }
        .btn-check:disabled { background:#475569; color:#cbd5e1; cursor:not-allowed; }
        .toggle-box { display:flex; align-items:center; justify-content:center; gap:10px; font-size:13px; color:var(--muted); margin-top:16px; }
        .toggle-box input { width:18px; height:18px; accent-color:var(--gold); cursor:pointer; }
        .success-box { background:rgba(34,197,94,.08); border:1px solid rgba(34,197,94,.3); border-radius:12px;
                       padding:16px; text-align:left; font-size:13px; color:#cbd5e1; margin-top:16px; }
        .success-box strong { color:#86efac; display:block; font-size:15px; margin-bottom:8px; }
        .receipt { padding:6px 2px 4px; }
        .receipt-icon { width:72px; height:72px; margin:0 auto 14px; border-radius:50%; display:grid; place-items:center;
                        background:rgba(34,197,94,.15); border:1px solid rgba(34,197,94,.4); color:#86efac; }
        .receipt-icon .icon { width:38px; height:38px; stroke-width:2.2; }
        .receipt h2 { font-size:22px; color:#86efac; margin-bottom:6px; }
        .receipt-sub { font-size:13px; color:var(--muted); margin-bottom:18px; }
        .receipt-amount { font-size:28px; font-weight:700; color:var(--gold); padding:14px 0; border-top:1px dashed var(--line); border-bottom:1px dashed var(--line); margin-bottom:6px; }
        .receipt-rows { margin:0; text-align:left; }
        .receipt-rows > div { display:flex; justify-content:space-between; align-items:baseline; gap:14px; padding:9px 0; border-bottom:1px solid var(--line); }
        .receipt-rows dt { color:var(--muted); font-size:12px; }
        .receipt-rows dd { margin:0; font-size:13px; font-weight:600; text-align:right; word-break:break-word; max-width:65%; }
        .receipt-foot { margin-top:18px; font-size:12px; color:var(--muted); }
        .merchant { font-size:12px; color:#64748b; margin-top:18px; }
        .icon { width:18px; height:18px; flex:none; }
        .sr-only { position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0,0,0,0); }
        [x-cloak] { display:none !important; }
        @media (prefers-reduced-motion:reduce) { * { transition-duration:.01ms !important; animation-duration:.01ms !important; } }
    </style>
</head>
<body>
<?php
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
$config = [
    'expiresAt' => (int) $expiresTimestamp * 1000,
    'statusUrl' => $statusUrl,
    'paid' => (bool) ($paid ?? false),
    'expired' => (bool) ($expired ?? false),
    'transaction' => $transaction ?? null,
    'icons' => [
        'clock' => icon('clock'),
        'check' => icon('check-circle'),
        'cross' => icon('x-circle'),
        'refresh' => icon('refresh'),
    ],
];
?>
<div class="card" x-data='qrPage(<?= json_encode($config, $flags) ?>)'>
    <div class="badge-qris"><?= icon('qr') ?> GoPay / QRIS Dinamis</div>
    <div class="amount-title" x-show="!paid" <?= !empty($paid) ? 'style="display:none"' : '' ?>>Total Pembayaran</div>
    <div class="amount-value" x-show="!paid" <?= !empty($paid) ? 'style="display:none"' : '' ?>><?= e($formattedAmount) ?></div>

    <!-- Alur pembayaran (disembunyikan saat lunas) -->
    <div class="flow-pending" x-show="!paid" <?= !empty($paid) ? 'style="display:none"' : '' ?>>
        <?php if (empty($expired) && empty($paid)): ?>
        <div class="qr-wrapper" x-show="!expired && !paid">
            <img src="<?= e($qrImageUrl) ?>" alt="Kode QRIS untuk pembayaran <?= e($formattedAmount) ?>">
        </div>
        <?php endif; ?>
        <?php if (!empty($expired)): ?>
        <div class="qr-closed">
            <span><?= icon('x-circle') ?></span>
            <span>QRIS Kedaluwarsa</span>
        </div>
        <?php endif; ?>
        <div class="timer-box" x-show="!expired">
            <span class="inline-flex"><span x-html="icons.clock" aria-hidden="true"></span> Batas Waktu Pembayaran</span>
            <span class="timer-val" x-text="clock" aria-live="polite">00:00</span>
        </div>

        <div class="status-badge" :class="expired ? 'status-expired' : 'status-pending'" role="status" aria-live="polite">
            <span x-html="expired ? icons.cross : icons.clock"></span>
            <span x-text="statusText">Menunggu Pembayaran</span>
        </div>

        <button class="btn-check" type="button" @click="check()" :disabled="checking || expired" x-show="!expired">
            <span class="spinner" x-show="checking" aria-hidden="true"></span>
            <span x-text="checking ? 'Memeriksa...' : 'Cek Status Pembayaran'">Cek Status Pembayaran</span>
        </button>

        <label class="toggle-box" x-show="!expired">
            <input type="checkbox" :checked="auto" @change="toggleAuto($event.target.checked)" :disabled="expired">
            <span>Cek otomatis setiap 8 detik (Opsional)</span>
        </label>
    </div>

    <!-- Struk sukses -->
    <div class="receipt" x-show="paid" x-cloak <?= empty($paid) ? 'style="display:none"' : '' ?>>
        <div class="receipt-icon" aria-hidden="true"><?= icon('check-circle') ?></div>
        <h2>Pembayaran Berhasil</h2>
        <p class="receipt-sub">Pembayaran telah dikonfirmasi dan diterima merchant.</p>
        <div class="receipt-amount"><?= e($formattedAmount) ?></div>
        <dl class="receipt-rows">
            <div><dt>Order ID</dt><dd x-text="transaction?.order_id || transaction?.transaction_id || '-'"><?= e($transaction['order_id'] ?? $transaction['transaction_id'] ?? '-') ?></dd></div>
            <div><dt>Sumber Dana</dt><dd x-text="transaction?.payer_issuer || 'GoPay / Bank'"><?= e($transaction['payer_issuer'] ?? 'GoPay / Bank') ?></dd></div>
            <div><dt>Waktu</dt><dd x-text="transaction?.transaction_time ? new Date(transaction.transaction_time).toLocaleString('id-ID') : '-'"><?php
                $txTime = $transaction['transaction_time'] ?? '';
                try { echo e((new DateTimeImmutable((string) $txTime))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d M Y, H:i')); }
                catch (Throwable) { echo '-'; }
            ?></dd></div>
            <div><dt>TRX ID</dt><dd><code><?= e($trxId ?? '-') ?></code></dd></div>
        </dl>
        <div class="receipt-foot">Terima kasih telah melakukan pembayaran.</div>
    </div>

    <?php if (!empty($merchantName)): ?><div class="merchant"><?= e($merchantName) ?></div><?php endif; ?>
</div>
<script src="/assets/app.js" defer></script>
<script src="/assets/alpine.min.js" defer></script>
</body>
</html>
