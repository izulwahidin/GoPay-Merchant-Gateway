<?php /** @var \GopayGateway\Domain\Tenant $tenant */ ?>
<section class="page-head">
    <div>
        <h1>Webhook</h1>
        <p class="muted">Antrean pengiriman event tenant ini.</p>
    </div>
    <a class="button ghost small" href="/dashboard/settings">Konfigurasi</a>
</section>

<section class="card">
    <?php if (empty($deliveries)): ?>
        <p class="muted">Belum ada pengiriman webhook.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Waktu</th><th>Event</th><th>Status</th><th>Attempt</th><th>Respons</th><th>Error</th></tr></thead>
                <tbody>
                <?php foreach ($deliveries as $delivery): ?>
                    <tr>
                        <td><?= e($delivery['created_at']) ?></td>
                        <td><code><?= e($delivery['event']) ?></code></td>
                        <td><span class="badge <?= strtolower((string) $delivery['status']) ?>"><?= e($delivery['status']) ?></span></td>
                        <td><?= (int) $delivery['attempts'] ?></td>
                        <td><?= e($delivery['response_code'] ?? '-') ?></td>
                        <td><?= e(mb_substr((string) ($delivery['last_error'] ?? ''), 0, 80)) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Cara verifikasi tanda tangan</h2>
    <pre><code>$signature = $_SERVER['HTTP_X_GOPAY_SIGNATURE'] ?? '';
$expected = 'sha256=' . hash_hmac('sha256', file_get_contents('php://input'), SECRET);
if (!hash_equals($expected, $signature)) { /* tolak */ }</code></pre>
    <p class="muted">Event yang dikirim: <code>payment.paid</code>, <code>payment.expired</code>, dan <code>webhook.test</code>.</p>
</section>
