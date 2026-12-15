<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "";
$perPage = 15;
$page = max(1, (int) ($_GET["page"] ?? 1));

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'reserved') AS reserved,
        SUM(status = 'picked_up') AS picked_up,
        SUM(status = 'cancelled') AS cancelled,
        SUM(status = 'expired') AS expired,
        COALESCE(SUM(CASE WHEN status = 'picked_up' THEN total_price ELSE 0 END), 0) AS revenue
     FROM reservations"
)->fetch();

$where = "WHERE 1=1";
$params = [];

if ($search !== "") {
    $where .= " AND (u.name LIKE ? OR u.email LIKE ? OR f.name LIKE ? OR r.name LIKE ? OR rs.pickup_code LIKE ?)";
    $kw = "%$search%";
    array_push($params, $kw, $kw, $kw, $kw, $kw);
}
if (in_array($status, ["reserved", "picked_up", "cancelled", "expired"], true)) {
    $where .= " AND rs.status = ?";
    $params[] = $status;
}

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM reservations rs
     JOIN users u ON u.id = rs.user_id
     JOIN foods f ON f.id = rs.food_id
     JOIN restaurants r ON r.id = f.restaurant_id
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
        rs.id, rs.quantity, rs.total_price, rs.pickup_code, rs.status,
        rs.reserved_at, rs.expires_at, rs.picked_up_at,
        u.name AS user_name, u.email AS user_email,
        f.name AS food_name,
        r.name AS restaurant_name
     FROM reservations rs
     JOIN users u ON u.id = rs.user_id
     JOIN foods f ON f.id = rs.food_id
     JOIN restaurants r ON r.id = f.restaurant_id
     $where
     ORDER BY rs.reserved_at DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$reservations = $stmt->fetchAll();

$base = "../";
$pageTitle = "Manajemen Reservasi";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Manajemen Reservasi</h1>
        <p>Pantau seluruh reservasi dan status pickup di SANTAP+.</p>
    </div>

    <section class="stats cols-5">
        <div class="stat-card">
            <div class="stat-label">Total Reservasi</div>
            <div class="stat-value"><?= (int) ($stats["total"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Reserved</div>
            <div class="stat-value"><?= (int) ($stats["reserved"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Picked Up</div>
            <div class="stat-value"><?= (int) ($stats["picked_up"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Cancelled / Expired</div>
            <div class="stat-value"><?= (int) ($stats["cancelled"] ?? 0) + (int) ($stats["expired"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pendapatan Pickup</div>
            <div class="stat-value">Rp <?= number_format((float) ($stats["revenue"] ?? 0), 0, ",", "."); ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Daftar Reservasi</h2>
        </div>

        <form method="GET" class="filter-bar">
            <input type="text" name="search" value="<?= e($search); ?>" placeholder="User / email / makanan / restoran / pickup code...">
            <select name="status">
                <option value="">Semua Status</option>
                <option value="reserved" <?= $status === "reserved" ? "selected" : ""; ?>>Reserved</option>
                <option value="picked_up" <?= $status === "picked_up" ? "selected" : ""; ?>>Picked Up</option>
                <option value="cancelled" <?= $status === "cancelled" ? "selected" : ""; ?>>Cancelled</option>
                <option value="expired" <?= $status === "expired" ? "selected" : ""; ?>>Expired</option>
            </select>
            <button type="submit" class="btn">Terapkan</button>
            <?php if ($search !== "" || $status !== ""): ?>
                <a href="reservations.php" class="btn outline">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (!$reservations): ?>
            <div class="empty"><p>Tidak ada reservasi yang ditemukan.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Makanan</th>
                            <th>Restoran</th>
                            <th>Jumlah</th>
                            <th>Total</th>
                            <th>Pickup Code</th>
                            <th>Status</th>
                            <th>Waktu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reservations as $reservation): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($reservation["user_name"]); ?></div>
                                    <div class="cell-sub"><?= e($reservation["user_email"]); ?></div>
                                </td>
                                <td><?= e($reservation["food_name"]); ?></td>
                                <td><?= e($reservation["restaurant_name"]); ?></td>
                                <td><?= (int) $reservation["quantity"]; ?> porsi</td>
                                <td><?= $reservation["total_price"] == 0 ? "Gratis" : "Rp " . number_format((float) $reservation["total_price"], 0, ",", "."); ?></td>
                                <td><strong><?= e($reservation["pickup_code"]); ?></strong></td>
                                <td>
                                    <span class="status <?= e($reservation["status"]); ?>">
                                        <?= e(strtoupper(str_replace("_", " ", $reservation["status"]))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?= date("d M Y H:i", strtotime($reservation["reserved_at"])); ?>
                                    <?php if ($reservation["picked_up_at"]): ?>
                                        <div class="cell-sub">Diambil: <?= date("d M H:i", strtotime($reservation["picked_up_at"])); ?></div>
                                    <?php endif; ?>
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
                        if ($search !== "") {
                            $q["search"] = $search;
                        }
                        if ($status !== "") {
                            $q["status"] = $status;
                        }
                        ?>
                        <a href="reservations.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
