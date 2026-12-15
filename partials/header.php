<?php
/* Dipakai di semua halaman.
   Isi sebelum include:
     $base      -> "" atau "../"
     $pageTitle -> judul tab browser
     Ikon memakai fungsi icon() dari config/database.php (SVG inline). */
$base = $base ?? "../";
$pageTitle = $pageTitle ?? "SANTAP+";
$me = $_SESSION["user"] ?? null;
$role = $me["role"] ?? "";
$here = basename($_SERVER["SCRIPT_NAME"]);

$menus = [
    "user" => [
        "user/dashboard.php" => "Dashboard",
        "user/reservations.php" => "Reservasi",
        "user/favorites.php" => "Favorit",
        "user/notifications.php" => "Notifikasi",
        "user/profile.php" => "Profil",
    ],
    "restaurant" => [
        "restaurant/dashboard.php" => "Dashboard",
        "restaurant/food_create.php" => "Tambah Makanan",
        "restaurant/pickup_verify.php" => "Verifikasi Pickup",
        "restaurant/pickup_history.php" => "Riwayat",
        "restaurant/statistics.php" => "Statistik",
        "restaurant/profile.php" => "Profil",
    ],
    "admin" => [
        "admin/dashboard.php" => "Dashboard",
        "admin/restaurant_approval.php" => "Persetujuan",
        "admin/restaurants.php" => "Restoran",
        "admin/foods.php" => "Makanan",
        "admin/categories.php" => "Kategori",
        "admin/users.php" => "Users",
        "admin/reservations.php" => "Reservasi",
        "admin/statistics.php" => "Statistik",
        "admin/activity_logs.php" => "Log",
    ],
];

$unread = 0;
if ($role === "user" && isset($pdo)) {
    $q = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $q->execute([$me["id"]]);
    $unread = (int) $q->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#3a010f">
    <title><?= e($pageTitle) ?> | SANTAP+</title>
    <link rel="icon" href="<?= $base ?>assets/img/brand-logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="<?= $base ?>assets/css/style.css">
</head>
<body>
<header class="site-header">
    <div class="container">
        <a class="brand" href="<?= $base ?>index.php"><img src="<?= $base ?>assets/img/brand-logo.jpg" alt="">SANTAP+</a>
        <nav>
            <?php foreach ($menus[$role] ?? [] as $path => $label): ?>
                <a href="<?= $base . $path ?>" class="<?= basename($path) === $here ? "active" : "" ?>">
                    <?= $label ?>
                    <?php if ($path === "user/notifications.php" && $unread > 0): ?>
                        <span class="count"><?= $unread > 99 ? "99+" : $unread ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>

            <?php if ($me): ?>
                <a class="push" href="<?= $base ?>auth/logout.php">Keluar</a>
            <?php else: ?>
                <a class="push" href="<?= $base ?>auth/login.php">Masuk</a>
                <a href="<?= $base ?>auth/register.php">Daftar</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
