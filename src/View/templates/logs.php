<section class="page-head">
    <div>
        <h1>Log Aktivitas</h1>
        <p class="muted">Aktivitas gateway untuk tenant ini.</p>
    </div>
    <a class="button ghost small" href="/dashboard">Kembali</a>
</section>

<section class="card">
    <?php if (empty($logs)): ?>
        <p class="muted">Belum ada log.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Waktu</th><th>Level</th><th>Pesan</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e($log['created_at']) ?></td>
                        <td><span class="badge <?= strtolower((string) $log['level']) ?>"><?= e($log['level']) ?></span></td>
                        <td><?= e($log['message']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
