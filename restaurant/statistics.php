<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("restaurant");

$userId = (int) $_SESSION["user"]["id"];

try {
    $stmt = $pdo->prepare("SELECT * FROM restaurants WHERE user_id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Data restoran tidak ditemukan.");
    }
    $restaurantId = (int) $restaurant["id"];

    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_foods,
            SUM(status = 'active') AS active_foods,
            SUM(status = 'sold_out') AS sold_out_foods,
            SUM(status = 'expired') AS expired_foods,
            COALESCE(SUM(quantity), 0) AS total_portions,
            COALESCE(SUM(available_quantity), 0) AS available_portions
         FROM foods
         WHERE restaurant_id = ?"
    );
    $stmt->execute([$restaurantId]);
    $foodStats = $stmt->fetch();

    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_reservations,
            SUM(r.status = 'picked_up') AS picked_up,
            SUM(r.status = 'reserved') AS reserved,
            SUM(r.status = 'cancelled') AS cancelled,
            SUM(r.status = 'expired') AS expired,
            COALESCE(SUM(CASE WHEN r.status = 'picked_up' THEN r.quantity ELSE 0 END), 0) AS rescued_portions,
            COALESCE(SUM(CASE WHEN r.status = 'picked_up' THEN r.total_price ELSE 0 END), 0) AS total_revenue
         FROM reservations r
         INNER JOIN foods f ON r.food_id = f.id
         WHERE f.restaurant_id = ?"
    );
    $stmt->execute([$restaurantId]);
    $resStats = $stmt->fetch();

    $pickedUp = (int) ($resStats["picked_up"] ?? 0);
    $finished = $pickedUp + (int) ($resStats["cancelled"] ?? 0) + (int) ($resStats["expired"] ?? 0);
    $successRate = $finished > 0 ? ($pickedUp / $finished) * 100 : 0;

    $stmt = $pdo->prepare(
        "SELECT
            f.name,
            f.method,
            COUNT(r.id) AS total_orders,
            COALESCE(SUM(CASE WHEN r.status = 'picked_up' THEN r.quantity ELSE 0 END), 0) AS rescued_qty,
            COALESCE(SUM(CASE WHEN r.status = 'picked_up' THEN r.total_price ELSE 0 END), 0) AS revenue
         FROM foods f
         LEFT JOIN reservations r ON r.food_id = f.id
         WHERE f.restaurant_id = ?
         GROUP BY f.id, f.name, f.method
         ORDER BY rescued_qty DESC, total_orders DESC
         LIMIT 5"
    );
    $stmt->execute([$restaurantId]);
    $topFoods = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}

$base = "../";
$pageTitle = "Statistik Restoran";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Statistik Restoran</h1>
        <p>Ringkasan performa penyelamatan makanan dan pendapatan untuk <?= e($restaurant["name"]); ?>.</p>
    </div>

    <section class="stats cols-4">
        <div class="stat-card">
            <div class="stat-label">Total Makanan</div>
            <div class="stat-value"><?= (int) ($foodStats["total_foods"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Porsi Terselamatkan</div>
            <div class="stat-value"><?= (int) ($resStats["rescued_portions"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pickup Success Rate</div>
            <div class="stat-value"><?= number_format($successRate, 1, ",", "."); ?>%</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Pendapatan</div>
            <div class="stat-value">Rp <?= number_format((float) ($resStats["total_revenue"] ?? 0), 0, ",", "."); ?></div>
        </div>
    </section>

    <section class="stats cols-4">
        <div class="stat-card">
            <div class="stat-label">Total Reservasi</div>
            <div class="stat-value"><?= (int) ($resStats["total_reservations"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Menunggu Pickup</div>
            <div class="stat-value"><?= (int) ($resStats["reserved"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Dibatalkan</div>
            <div class="stat-value"><?= (int) ($resStats["cancelled"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Kedaluwarsa</div>
            <div class="stat-value"><?= (int) ($resStats["expired"] ?? 0); ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>5 Makanan Teratas</h2>
        </div>

        <?php if (empty($topFoods)): ?>
            <div class="empty">
                <p>Belum ada data makanan untuk ditampilkan.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Makanan</th>
                            <th>Metode</th>
                            <th>Total Reservasi</th>
                            <th>Porsi Diambil</th>
                            <th>Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topFoods as $item): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($item["name"]); ?></div></td>
                                <td><?= $item["method"] === "free" ? "Gratis" : "Berbayar"; ?></td>
                                <td><?= (int) $item["total_orders"]; ?></td>
                                <td><?= (int) $item["rescued_qty"]; ?> porsi</td>
                                <td>Rp <?= number_format((float) $item["revenue"], 0, ",", "."); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
