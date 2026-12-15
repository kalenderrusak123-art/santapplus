<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("admin");

$userStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_users,
        SUM(role = 'user') AS total_customers,
        SUM(role = 'restaurant') AS total_restaurants_account,
        SUM(role = 'admin') AS total_admins,
        SUM(status = 'active') AS active_accounts,
        SUM(status = 'inactive') AS inactive_accounts
     FROM users"
)->fetch();

$restaurantStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_restaurants,
        SUM(status = 'approved') AS approved_restaurants,
        SUM(status = 'pending') AS pending_restaurants,
        SUM(status = 'rejected') AS rejected_restaurants
     FROM restaurants"
)->fetch();

$foodStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_foods,
        SUM(status = 'active') AS active_foods,
        SUM(status = 'sold_out') AS sold_out_foods,
        SUM(status = 'expired') AS expired_foods,
        SUM(status = 'closed') AS closed_foods,
        COALESCE(SUM(quantity), 0) AS total_food_quantity,
        COALESCE(SUM(available_quantity), 0) AS available_food_quantity
     FROM foods"
)->fetch();

$reservationStats = $pdo->query(
    "SELECT
        COUNT(*) AS total_reservations,
        SUM(status = 'reserved') AS reserved,
        SUM(status = 'picked_up') AS picked_up,
        SUM(status = 'cancelled') AS cancelled,
        SUM(status = 'expired') AS expired,
        COALESCE(SUM(quantity), 0) AS reserved_quantity,
        COALESCE(SUM(CASE WHEN status = 'picked_up' THEN quantity ELSE 0 END), 0) AS rescued_quantity,
        COALESCE(SUM(CASE WHEN status = 'picked_up' THEN total_price ELSE 0 END), 0) AS successful_revenue
     FROM reservations"
)->fetch();

$totalCompleted = (int) ($reservationStats["picked_up"] ?? 0);
$totalFinished = $totalCompleted + (int) ($reservationStats["cancelled"] ?? 0) + (int) ($reservationStats["expired"] ?? 0);
$pickupSuccessRate = $totalFinished > 0 ? ($totalCompleted / $totalFinished) * 100 : 0;

$topFoods = $pdo->query(
    "SELECT f.name AS food_name, r.name AS restaurant_name, SUM(rs.quantity) AS total_ordered
     FROM reservations rs
     JOIN foods f ON f.id = rs.food_id
     JOIN restaurants r ON r.id = f.restaurant_id
     WHERE rs.status != 'cancelled'
     GROUP BY f.id, f.name, r.id, r.name
     ORDER BY total_ordered DESC
     LIMIT 10"
)->fetchAll();

$topRestaurants = $pdo->query(
    "SELECT
        r.name AS restaurant_name,
        COUNT(rs.id) AS total_reservations,
        COALESCE(SUM(CASE WHEN rs.status = 'picked_up' THEN rs.quantity ELSE 0 END), 0) AS rescued_quantity
     FROM restaurants r
     LEFT JOIN foods f ON f.restaurant_id = r.id
     LEFT JOIN reservations rs ON rs.food_id = f.id
     GROUP BY r.id, r.name
     ORDER BY total_reservations DESC
     LIMIT 10"
)->fetchAll();

$recentActivities = $pdo->query(
    "SELECT al.action, al.description, al.created_at, u.name AS user_name
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.created_at DESC
     LIMIT 10"
)->fetchAll();

$base = "../";
$pageTitle = "Statistik Sistem";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Statistik Sistem</h1>
        <p>Ringkasan metrik pengguna, restoran, makanan, dan penyelamatan pangan di SANTAP+.</p>
    </div>

    <section class="stats cols-5">
        <div class="stat-card">
            <div class="stat-label">Total Akun</div>
            <div class="stat-value"><?= (int) ($userStats["total_users"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Restoran Approved</div>
            <div class="stat-value"><?= (int) ($restaurantStats["approved_restaurants"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Porsi Terselamatkan</div>
            <div class="stat-value"><?= (int) ($reservationStats["rescued_quantity"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pickup Success Rate</div>
            <div class="stat-value"><?= number_format($pickupSuccessRate, 1, ",", "."); ?>%</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pendapatan Pickup</div>
            <div class="stat-value">Rp <?= number_format((float) ($reservationStats["successful_revenue"] ?? 0), 0, ",", "."); ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>10 Makanan Paling Banyak Dipesan</h2></div>
        <?php if (!$topFoods): ?>
            <div class="empty"><p>Belum ada data.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Makanan</th><th>Restoran</th><th>Jumlah Dipesan</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topFoods as $food): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($food["food_name"]); ?></div></td>
                                <td><?= e($food["restaurant_name"]); ?></td>
                                <td><?= (int) $food["total_ordered"]; ?> porsi</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head"><h2>10 Restoran Paling Aktif</h2></div>
        <?php if (!$topRestaurants): ?>
            <div class="empty"><p>Belum ada data.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Restoran</th><th>Total Reservasi</th><th>Porsi Diselamatkan</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topRestaurants as $restaurant): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($restaurant["restaurant_name"]); ?></div></td>
                                <td><?= (int) $restaurant["total_reservations"]; ?></td>
                                <td><?= (int) $restaurant["rescued_quantity"]; ?> porsi</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Aktivitas Sistem Terbaru</h2>
            <a href="activity_logs.php" class="btn outline sm">Lihat Semua Log</a>
        </div>
        <?php if (!$recentActivities): ?>
            <div class="empty"><p>Belum ada aktivitas.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Waktu</th><th>User</th><th>Action</th><th>Deskripsi</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentActivities as $activity): ?>
                            <tr>
                                <td><?= date("d M Y H:i", strtotime($activity["created_at"])); ?></td>
                                <td><?= e($activity["user_name"] ?? "System"); ?></td>
                                <td><span class="tag"><?= e($activity["action"]); ?></span></td>
                                <td><?= e($activity["description"]); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
