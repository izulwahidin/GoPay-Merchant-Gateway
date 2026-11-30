<section class="page-head">
    <div>
        <h1>Pembayaran</h1>
        <p class="muted">Riwayat QRIS dinamis tenant ini.</p>
    </div>
    <a class="button ghost small" href="/dashboard">Kembali</a>
</section>

<section class="card">
    <?php if (empty($payments)): ?>
        <p class="muted">Belum ada pembayaran.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Waktu</th><th>TRX-ID</th><th>Nominal</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $payment): ?>
                    <tr>
                        <td><?= e($payment->createdAt->format('d M Y H:i')) ?></td>
                        <td><code><?= e($payment->trxId) ?></code></td>
                        <td><?= money_idr($payment->amount) ?></td>
                        <?php $status = $payment->effectiveStatus(); ?>
                        <td><span class="badge <?= strtolower($status->value) ?>"><?= e($status->value) ?></span></td>
                        <td><a href="/qr/<?= e($payment->qrisId) ?>">Lihat QR</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
