<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$success = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $foodId = (int) ($_POST["food_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($foodId <= 0) {
        header("Location: foods.php?error=" . urlencode("ID makanan tidak valid."));
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT f.*, r.name AS restaurant_name, r.status AS restaurant_status
             FROM foods f
             JOIN restaurants r ON r.id = f.restaurant_id
             WHERE f.id = ?
             FOR UPDATE"
        );
        $stmt->execute([$foodId]);
        $food = $stmt->fetch();

        if (!$food) {
            throw new Exception("Makanan tidak ditemukan.");
        }

        if ($action === "close") {
            if ($food["status"] === "closed") {
                throw new Exception("Makanan sudah ditutup.");
            }
            if ($food["status"] === "expired") {
                throw new Exception("Makanan sudah expired.");
            }
            $pdo->prepare("UPDATE foods SET status = 'closed' WHERE id = ?")->execute([$foodId]);
            $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'admin_close_food', ?)")
                ->execute([$_SESSION["user"]["id"], "Menutup makanan: " . $food["name"]]);
            $pdo->commit();
            header("Location: foods.php?success=" . urlencode("Makanan berhasil ditutup."));
            exit;
        }

        if ($action === "reopen") {
            if ($food["status"] === "active") {
                throw new Exception("Makanan masih aktif.");
            }
            if ($food["status"] === "expired") {
                throw new Exception("Makanan sudah expired dan tidak dapat dibuka kembali.");
            }
            if ((int) $food["available_quantity"] <= 0) {
                throw new Exception("Stok makanan sudah habis.");
            }
            if (strtotime($food["pickup_end"]) <= time()) {
                throw new Exception("Waktu pickup sudah berakhir.");
            }
            $pdo->prepare("UPDATE foods SET status = 'active' WHERE id = ?")->execute([$foodId]);
            $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'admin_reopen_food', ?)")
                ->execute([$_SESSION["user"]["id"], "Membuka kembali makanan: " . $food["name"]]);
            $pdo->commit();
            header("Location: foods.php?success=" . urlencode("Makanan berhasil dibuka kembali."));
            exit;
        }

        throw new Exception("Aksi tidak dikenali.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header("Location: foods.php?error=" . urlencode($e->getMessage()));
        exit;
    }
}

$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "";
$method = $_GET["method"] ?? "";
$perPage = 15;
$page = max(1, (int) ($_GET["page"] ?? 1));

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'active') AS active,
        SUM(status = 'sold_out') AS sold_out,
        SUM(status = 'expired') AS expired,
        SUM(status = 'closed') AS closed,
        COALESCE(SUM(available_quantity), 0) AS available_stock
     FROM foods"
)->fetch();

$where = "WHERE 1=1";
$params = [];

if ($search !== "") {
    $where .= " AND (f.name LIKE ? OR f.description LIKE ? OR r.name LIKE ? OR c.name LIKE ?)";
    $kw = "%$search%";
    array_push($params, $kw, $kw, $kw, $kw);
}
if (in_array($status, ["active", "sold_out", "expired", "closed"], true)) {
    $where .= " AND f.status = ?";
    $params[] = $status;
}
if (in_array($method, ["free", "paid"], true)) {
    $where .= " AND f.method = ?";
    $params[] = $method;
}

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM foods f JOIN restaurants r ON r.id = f.restaurant_id LEFT JOIN categories c ON c.id = f.category_id $where"
);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT f.*, r.name AS restaurant_name, r.status AS restaurant_status, c.name AS category_name
     FROM foods f
     JOIN restaurants r ON r.id = f.restaurant_id
     LEFT JOIN categories c ON c.id = f.category_id
     $where
     ORDER BY f.created_at DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$foods = $stmt->fetchAll();

function foodStatusClass($status)
{
    return match ($status) {
        "active"   => "status-active",
        "sold_out" => "status-soldout",
        "expired"  => "status-expired",
        "closed"   => "status-closed",
        default    => "",
    };
}

$base = "../";
$pageTitle = "Manajemen Makanan";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Manajemen Makanan</h1>
        <p>Pantau dan kelola seluruh makanan surplus yang terdaftar di SANTAP+.</p>
    </div>

    <?php if ($success !== ""): ?>
        <div class="alert success"><?= e($success); ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <section class="stats cols-5">
        <div class="stat-card">
            <div class="stat-label">Total Makanan</div>
            <div class="stat-value"><?= (int) ($stats["total"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Aktif</div>
            <div class="stat-value"><?= (int) ($stats["active"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Sold Out</div>
            <div class="stat-value"><?= (int) ($stats["sold_out"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Expired / Closed</div>
            <div class="stat-value"><?= (int) ($stats["expired"] ?? 0) + (int) ($stats["closed"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Stok Tersedia</div>
            <div class="stat-value"><?= (int) ($stats["available_stock"] ?? 0); ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Daftar Makanan</h2>
        </div>

        <form method="GET" class="filter-bar">
            <input type="text" name="search" value="<?= e($search); ?>" placeholder="Nama makanan / restoran / kategori...">
            <select name="status">
                <option value="">Semua Status</option>
                <option value="active" <?= $status === "active" ? "selected" : ""; ?>>Active</option>
                <option value="sold_out" <?= $status === "sold_out" ? "selected" : ""; ?>>Sold Out</option>
                <option value="expired" <?= $status === "expired" ? "selected" : ""; ?>>Expired</option>
                <option value="closed" <?= $status === "closed" ? "selected" : ""; ?>>Closed</option>
            </select>
            <select name="method">
                <option value="">Semua Metode</option>
                <option value="free" <?= $method === "free" ? "selected" : ""; ?>>Gratis</option>
                <option value="paid" <?= $method === "paid" ? "selected" : ""; ?>>Berbayar</option>
            </select>
            <button type="submit" class="btn">Terapkan</button>
            <?php if ($search !== "" || $status !== "" || $method !== ""): ?>
                <a href="foods.php" class="btn outline">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (!$foods): ?>
            <div class="empty"><p>Tidak ada makanan yang ditemukan.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Makanan</th>
                            <th>Restoran</th>
                            <th>Harga</th>
                            <th>Stok</th>
                            <th>Pickup</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($foods as $food): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($food["name"]); ?></div>
                                    <div class="cell-sub"><?= e($food["category_name"] ?? "Tanpa kategori"); ?></div>
                                </td>
                                <td><?= e($food["restaurant_name"]); ?></td>
                                <td>
                                    <?= $food["method"] === "free" ? "Gratis" : "Rp " . number_format((float) $food["rescue_price"], 0, ",", "."); ?>
                                    <?php if ((float) $food["original_price"] > 0): ?>
                                        <div class="cell-sub">Normal: Rp <?= number_format((float) $food["original_price"], 0, ",", "."); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= (int) $food["available_quantity"]; ?> / <?= (int) $food["quantity"]; ?></td>
                                <td>
                                    <?= date("d M H:i", strtotime($food["pickup_start"])); ?>
                                    <div class="cell-sub">s/d <?= date("d M H:i", strtotime($food["pickup_end"])); ?></div>
                                </td>
                                <td>
                                    <span class="status <?= e(foodStatusClass($food["status"])); ?>">
                                        <?= e(strtoupper(str_replace("_", " ", $food["status"]))); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="row-actions">
                                        <?php if (!in_array($food["status"], ["closed", "expired", "sold_out"], true)): ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="food_id" value="<?= (int) $food["id"]; ?>">
                                                <input type="hidden" name="action" value="close">
                                                <button type="submit" class="btn danger sm">Tutup</button>
                                            </form>
                                        <?php elseif ($food["status"] === "closed"): ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="food_id" value="<?= (int) $food["id"]; ?>">
                                                <input type="hidden" name="action" value="reopen">
                                                <button type="submit" class="btn sm">Buka Kembali</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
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
                        if ($method !== "") {
                            $q["method"] = $method;
                        }
                        ?>
                        <a href="foods.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
