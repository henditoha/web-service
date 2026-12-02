<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
Session::requireRole(['admin']);
Csrf::token();

$repository = new MembershipRepository(getDbConnection());
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Csrf::validateRequest()) {
            throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
        }

        $paymentId = filter_var($_POST['payment_id'] ?? null, FILTER_VALIDATE_INT);
        $decision = (string)($_POST['decision'] ?? '');
        $note = trim((string)($_POST['review_note'] ?? ''));
        if ($paymentId === false || !in_array($decision, ['approve', 'reject'], true)) {
            throw new RuntimeException('Data pemeriksaan pembayaran tidak valid.');
        }

        $repository->reviewPayment(
            (int)$paymentId,
            (int)Session::get('user_id'),
            $decision === 'approve',
            $note
        );
        $message = $decision === 'approve'
            ? 'Pembayaran disetujui dan masa anggota diperbarui.'
            : 'Pembayaran ditolak.';
    } catch (Throwable $exception) {
        $error = $exception instanceof PDOException
            ? 'Pemeriksaan pembayaran gagal disimpan.'
            : $exception->getMessage();
    }
}

$payments = $repository->findPaymentsForAdmin();
$fullName = (string)Session::get('full_name', 'Pengguna');
$userRole = (string)Session::get('role', 'admin');
$adminPageTitle = 'Approval Pembayaran';
$pendingPayments = count(array_filter(
    $payments,
    static fn(array $payment): bool => $payment['status'] === 'submitted'
));
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Approval Pembayaran | Admin HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="bg-slate-50 text-slate-800 flex h-screen overflow-hidden">
<?php include_once APP_ROOT . '/app/views/partials/sidebar.php'; ?>
<div class="flex-1 flex flex-col min-w-0 overflow-hidden">
    <?php include APP_ROOT . '/app/views/partials/admin_header.php'; ?>
    <main class="flex-1 overflow-y-auto bg-slate-50 p-4 sm:p-6 lg:p-8">
        <div class="mx-auto max-w-7xl space-y-6">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-sm text-slate-500">Manajemen keanggotaan</p>
                    <h2 class="mt-1 text-3xl font-bold">Persetujuan pembayaran</h2>
                    <p class="mt-2 text-sm text-slate-600">Periksa bukti transfer sebelum mengaktifkan atau memperpanjang masa anggota.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="membership_members.php" class="rounded-lg border bg-white px-4 py-2 text-sm font-semibold">Daftar anggota</a>
                    <a href="membership_admin.php" class="rounded-lg border bg-white px-4 py-2 text-sm font-semibold">Pengelolaan keanggotaan</a>
                </div>
            </div>

            <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                <strong><?= number_format($pendingPayments) ?></strong> pembayaran menunggu pemeriksaan.
            </div>
            <?php if ($message !== ''): ?>
                <p class="rounded-lg bg-green-50 p-4 text-green-800"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <p class="rounded-lg bg-red-50 p-4 text-red-800"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <section class="overflow-hidden rounded-2xl border bg-white">
                <div class="border-b p-6">
                    <h3 class="text-xl font-bold">Daftar pembayaran</h3>
                    <p class="mt-1 text-sm text-slate-600">Pembayaran yang menunggu ditampilkan lebih dahulu.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="p-3">Anggota</th>
                                <th class="p-3">Paket / tarif</th>
                                <th class="p-3">Bukti</th>
                                <th class="p-3">Status</th>
                                <th class="p-3">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($payments as $payment): ?>
                            <tr class="border-t align-top">
                                <td class="p-3">
                                    <strong><?= htmlspecialchars($payment['full_name'], ENT_QUOTES, 'UTF-8') ?></strong><br>
                                    <?= htmlspecialchars($payment['email'], ENT_QUOTES, 'UTF-8') ?><br>
                                    <span class="text-slate-500"><?= $payment['category'] === 'institution' ? 'Institusi: ' . htmlspecialchars((string)$payment['institution_name'], ENT_QUOTES, 'UTF-8') : 'Pribadi' ?></span>
                                </td>
                                <td class="p-3">
                                    <?= htmlspecialchars($payment['plan_name'], ENT_QUOTES, 'UTF-8') ?><br>
                                    Rp <?= number_format((float)$payment['amount'], 0, ',', '.') ?><br>
                                    <?= $payment['expiry_mode'] === 'fixed_date' ? 'Sampai ' . htmlspecialchars((string)$payment['fixed_expires_on'], ENT_QUOTES, 'UTF-8') : (int)$payment['duration_days'] . ' hari' ?>
                                </td>
                                <td class="p-3">
                                    <a class="font-semibold text-blue-700 underline" target="_blank" rel="noopener noreferrer" href="membership_proof.php?id=<?= (int)$payment['id'] ?>">Lihat bukti</a><br>
                                    <?= htmlspecialchars(date('d-m-Y H:i', strtotime($payment['submitted_at'])), ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td class="p-3">
                                    <?= htmlspecialchars(match ($payment['status']) { 'approved' => 'Disetujui', 'rejected' => 'Ditolak', default => 'Menunggu' }, ENT_QUOTES, 'UTF-8') ?>
                                </td>
                                <td class="p-3">
                                    <?php if ($payment['status'] === 'submitted'): ?>
                                        <form method="post" class="space-y-2">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="payment_id" value="<?= (int)$payment['id'] ?>">
                                            <input name="review_note" maxlength="500" placeholder="Catatan (opsional)" class="w-full rounded border p-2">
                                            <div class="flex gap-2">
                                                <button name="decision" value="approve" class="rounded bg-green-700 px-3 py-2 font-semibold text-white">Setujui</button>
                                                <button name="decision" value="reject" class="rounded bg-red-700 px-3 py-2 font-semibold text-white">Tolak</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-slate-500"><?= htmlspecialchars((string)($payment['review_note'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($payments === []): ?>
                            <tr><td class="p-6 text-slate-500" colspan="5">Belum ada pembayaran masuk.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>
</div>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('-translate-x-full');
    document.getElementById('sidebarOverlay').classList.toggle('hidden');
}
</script>
</body>
</html>
