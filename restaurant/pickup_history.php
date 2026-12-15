<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("restaurant");

$userId = (int) $_SESSION["user"]["id"];

$statusFilter = $_GET["status"] ?? "";
$search       = trim($_GET["search"] ?? "");
$allowedStatuses = ["reserved", "picked_up", "cancelled", "expired"];
if ($statusFilter !== "" && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

$perPage = 15;
$page    = max(1, (int) ($_GET["page"] ?? 1));

try {
    $stmt = $pdo->prepare("SELECT * FROM restaurants WHERE user_id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Data restoran tidak ditemukan.");
    }
} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}

try {
    $stmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total,
            SUM(r.status = 'picked_up') AS picked_up,
            SUM(r.status = 'reserved') AS reserved,
            SUM(r.status = 'cancelled') AS cancelled,
            SUM(r.status = 'expired') AS expired
         FROM reservations r
         INNER JOIN foods f ON r.food_id = f.id
         WHERE f.restaurant_id = ?"
    );
    $stmt->execute([$restaurant["id"]]);
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    $stats = [];
}

$totalReservations = (int) ($stats["total"] ?? 0);
$totalPickedUp     = (int) ($stats["picked_up"] ?? 0);
$totalReserved     = (int) ($stats["reserved"] ?? 0);
$totalCancelled    = (int) ($stats["cancelled"] ?? 0);
$totalExpired      = (int) ($stats["expired"] ?? 0);

$reservations = [];
$totalRows = 0;
$totalPages = 1;

try {
    $where = "WHERE foods.restaurant_id = ?";
    $params = [$restaurant["id"]];

    if ($statusFilter !== "") {
        $where .= " AND r.status = ?";
        $params[] = $statusFilter;
    }
    if ($search !== "") {
        $where .= " AND (foods.name LIKE ? OR users.name LIKE ? OR r.pickup_code LIKE ?)";
        $kw = "%$search%";
        array_push($params, $kw, $kw, $kw);
    }

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations r
         INNER JOIN foods ON r.food_id = foods.id
         INNER JOIN users ON r.user_id = users.id
         $where"
    );
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT
            r.*,
            foods.name AS food_name,
            foods.method AS food_method,
            users.name AS user_name,
            users.email AS user_email
         FROM reservations r
         INNER JOIN foods ON r.food_id = foods.id
         INNER JOIN users ON r.user_id = users.id
         $where
         ORDER BY r.reserved_at DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $reservations = $stmt->fetchAll();
} catch (PDOException $e) {
    $reservations = [];
}

function reservationStatusLabel($status)
{
    return match ($status) {
        "reserved"  => "Menunggu Pickup",
        "picked_up" => "Sudah Diambil",
        "cancelled" => "Dibatalkan",
        "expired"   => "Kedaluwarsa",
        default     => ucfirst($status),
    };
}

$base = "../";
$pageTitle = "Riwayat Pickup";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Riwayat Pickup</h1>
        <p>Lihat seluruh aktivitas reservasi makanan dari restoran kamu.</p>
    </div>

    <section class="stats cols-5">
        <div class="stat-card">
            <div class="stat-label">Total Reservasi</div>
            <div class="stat-value"><?= $totalReservations; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Sudah Diambil</div>
            <div class="stat-value"><?= $totalPickedUp; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Menunggu Pickup</div>
            <div class="stat-value"><?= $totalReserved; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Dibatalkan</div>
            <div class="stat-value"><?= $totalCancelled; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Kedaluwarsa</div>
            <div class="stat-value"><?= $totalExpired; ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Daftar Reservasi</h2>
        </div>

        <form method="GET" class="filter-bar">
            <input type="text" name="search" value="<?= e($search); ?>" placeholder="Cari makanan, pelanggan, atau kode pickup...">
            <select name="status">
                <option value="">Semua Status</option>
                <option value="reserved" <?= $statusFilter === "reserved" ? "selected" : ""; ?>>Menunggu Pickup</option>
                <option value="picked_up" <?= $statusFilter === "picked_up" ? "selected" : ""; ?>>Sudah Diambil</option>
                <option value="cancelled" <?= $statusFilter === "cancelled" ? "selected" : ""; ?>>Dibatalkan</option>
                <option value="expired" <?= $statusFilter === "expired" ? "selected" : ""; ?>>Kedaluwarsa</option>
            </select>
            <button type="submit" class="btn">Terapkan</button>
            <?php if ($search !== "" || $statusFilter !== ""): ?>
                <a href="pickup_history.php" class="btn outline">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (empty($reservations)): ?>
            <div class="empty">
                <h3>Belum ada data reservasi</h3>
                <p>Reservasi pelanggan akan muncul di sini.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Makanan</th>
                            <th>Pengguna</th>
                            <th>Jumlah</th>
                            <th>Pickup Code</th>
                            <th>Total</th>
                            <th>Reservasi</th>
                            <th>Pickup</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reservations as $reservation): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($reservation["food_name"]); ?></div>
                                    <div class="cell-sub"><?= $reservation["food_method"] === "free" ? "Gratis" : "Berbayar"; ?></div>
                                </td>
                                <td>
                                    <div class="cell-title"><?= e($reservation["user_name"]); ?></div>
                                    <div class="cell-sub"><?= e($reservation["user_email"]); ?></div>
                                </td>
                                <td><?= (int) $reservation["quantity"]; ?> porsi</td>
                                <td><strong><?= e($reservation["pickup_code"]); ?></strong></td>
                                <td><?= $reservation["total_price"] == 0 ? "Gratis" : "Rp " . number_format((float) $reservation["total_price"], 0, ",", "."); ?></td>
                                <td>
                                    <?= date("d M Y", strtotime($reservation["reserved_at"])); ?>
                                    <div class="cell-sub"><?= date("H:i", strtotime($reservation["reserved_at"])); ?></div>
                                </td>
                                <td>
                                    <?php if ($reservation["picked_up_at"]): ?>
                                        <?= date("d M Y", strtotime($reservation["picked_up_at"])); ?>
                                        <div class="cell-sub"><?= date("H:i", strtotime($reservation["picked_up_at"])); ?></div>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="status <?= e($reservation["status"]); ?>">
                                        <?= e(reservationStatusLabel($reservation["status"])); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination" aria-label="Navigasi halaman">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php
                        $q = ["page" => $i];
                        if ($statusFilter !== "") {
                            $q["status"] = $statusFilter;
                        }
                        if ($search !== "") {
                            $q["search"] = $search;
                        }
                        ?>
                        <a href="pickup_history.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
