<?php

declare(strict_types=1);

require_once APP_ROOT . '/config.php';
Session::start();
$memberId = (int)Session::get('membership_member_id', 0);
if ($memberId === 0) {
    header('Location: membership_login.php');
    exit();
}
if (!(new MembershipRepository(getDbConnection()))->isMemberActive($memberId)) {
    http_response_code(403);
    exit('Konten khusus hanya tersedia untuk anggota aktif.');
}
$contents = (new PublicSiteRepository(getDbConnection()))->findPremiumContents();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Konten Anggota HPII</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800">
<main class="mx-auto max-w-5xl p-4 py-8">
    <a class="font-semibold text-blue-700" href="membership_dashboard.php">&larr; Dashboard anggota</a>
    <h1 class="mt-5 text-3xl font-bold">Konten Khusus Anggota</h1>
    <div class="mt-6 grid gap-5 md:grid-cols-2">
        <?php foreach ($contents as $content): ?>
            <article class="rounded-xl border bg-white p-5 shadow-sm">
                <?php if (!empty($content['image_path'])): ?><img src="<?= htmlspecialchars($content['image_path'], ENT_QUOTES, 'UTF-8') ?>" alt="" class="mb-4 h-48 w-full rounded-lg object-cover"><?php endif; ?>
                <p class="text-sm text-slate-500"><?= htmlspecialchars(date('d-m-Y', strtotime($content['created_at'])), ENT_QUOTES, 'UTF-8') ?></p>
                <h2 class="mt-2 text-xl font-bold"><?= htmlspecialchars($content['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                <a class="mt-4 inline-block font-semibold text-blue-700" href="detail.php?id=<?= rawurlencode(encryptId($content['id'])) ?>">Baca konten &rarr;</a>
            </article>
        <?php endforeach; ?>
        <?php if ($contents === []): ?><p class="rounded-lg bg-white p-5 text-slate-600">Belum ada konten premium yang diterbitkan.</p><?php endif; ?>
    </div>
</main>
</body>
</html>
