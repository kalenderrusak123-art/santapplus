<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$success = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $restaurantId = (int) ($_POST["restaurant_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($restaurantId <= 0) {
        header("Location: restaurants.php?error=" . urlencode("ID restoran tidak valid."));
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT r.*, u.name AS owner_name, u.email AS owner_email
             FROM restaurants r
             JOIN users u ON u.id = r.user_id
             WHERE r.id = ?
             FOR UPDATE"
        );
        $stmt->execute([$restaurantId]);
        $restaurant = $stmt->fetch();

        if (!$restaurant) {
            throw new Exception("Restoran tidak ditemukan.");
        }

        if ($action === "approve") {
            if ($restaurant["status"] === "approved") {
                throw new Exception("Restoran sudah disetujui.");
            }
            $pdo->prepare("UPDATE restaurants SET status = 'approved' WHERE id = ?")->execute([$restaurantId]);
            $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, 'restaurant_approved', 'Restoran Disetujui', ?, '../restaurant/dashboard.php')"
            )->execute([$restaurant["user_id"], "Restoran Anda telah disetujui oleh admin dan sekarang dapat digunakan."]);
            $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'approve_restaurant', ?)"
            )->execute([$_SESSION["user"]["id"], "Menyetujui restoran: " . $restaurant["name"]]);

            $pdo->commit();
            header("Location: restaurants.php?success=" . urlencode("Restoran berhasil disetujui."));
            exit;
        }

        if ($action === "reject") {
            if ($restaurant["status"] === "rejected") {
                throw new Exception("Restoran sudah ditolak.");
            }
            $pdo->prepare("UPDATE restaurants SET status = 'rejected' WHERE id = ?")->execute([$restaurantId]);
            $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, 'restaurant_rejected', 'Restoran Ditolak', ?, '../restaurant/profile.php')"
            )->execute([$restaurant["user_id"], "Pengajuan restoran Anda ditolak oleh admin."]);
            $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'reject_restaurant', ?)"
            )->execute([$_SESSION["user"]["id"], "Menolak restoran: " . $restaurant["name"]]);

            $pdo->commit();
            header("Location: restaurants.php?success=" . urlencode("Restoran berhasil ditolak."));
            exit;
        }

        if ($action === "deactivate" || $action === "activate") {
            $newStatus = $action === "activate" ? "active" : "inactive";
            $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$newStatus, $restaurant["user_id"]]);
            $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, description) VALUES (?, ?, ?)"
            )->execute([
                $_SESSION["user"]["id"],
                $action === "activate" ? "activate_restaurant" : "deactivate_restaurant",
                ($action === "activate" ? "Mengaktifkan" : "Menonaktifkan") . " akun restoran: " . $restaurant["name"],
            ]);

            $pdo->commit();
            header("Location: restaurants.php?success=" . urlencode("Status akun restoran berhasil diperbarui."));
            exit;
        }

        throw new Exception("Aksi tidak dikenali.");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header("Location: restaurants.php?error=" . urlencode($e->getMessage()));
        exit;
    }
}

$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "";
$perPage = 15;
$page = max(1, (int) ($_GET["page"] ?? 1));

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'approved') AS approved,
        SUM(status = 'rejected') AS rejected
     FROM restaurants"
)->fetch();

$where = "WHERE 1=1";
$params = [];

if ($search !== "") {
    $where .= " AND (r.name LIKE ? OR r.address LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
    $kw = "%$search%";
    array_push($params, $kw, $kw, $kw, $kw);
}
if (in_array($status, ["pending", "approved", "rejected"], true)) {
    $where .= " AND r.status = ?";
    $params[] = $status;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM restaurants r JOIN users u ON u.id = r.user_id $where");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT r.*, u.name AS owner_name, u.email AS owner_email, u.status AS account_status
     FROM restaurants r
     JOIN users u ON u.id = r.user_id
     $where
     ORDER BY r.created_at DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$restaurants = $stmt->fetchAll();

$base = "../";
$pageTitle = "Manajemen Restoran";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Manajemen Restoran</h1>
        <p>Kelola persetujuan dan status akun restoran di SANTAP+.</p>
    </div>

    <?php if ($success !== ""): ?>
        <div class="alert success"><?= e($success); ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <section class="stats cols-4">
        <div class="stat-card">
            <div class="stat-label">Total Restoran</div>
            <div class="stat-value"><?= (int) ($stats["total"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Pending</div>
            <div class="stat-value"><?= (int) ($stats["pending"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Disetujui</div>
            <div class="stat-value"><?= (int) ($stats["approved"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Ditolak</div>
            <div class="stat-value"><?= (int) ($stats["rejected"] ?? 0); ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Daftar Restoran</h2>
        </div>

        <form method="GET" class="filter-bar">
            <input type="text" name="search" value="<?= e($search); ?>" placeholder="Nama restoran, pemilik, email, alamat...">
            <select name="status">
                <option value="">Semua Status</option>
                <option value="pending" <?= $status === "pending" ? "selected" : ""; ?>>Pending</option>
                <option value="approved" <?= $status === "approved" ? "selected" : ""; ?>>Approved</option>
                <option value="rejected" <?= $status === "rejected" ? "selected" : ""; ?>>Rejected</option>
            </select>
            <button type="submit" class="btn">Terapkan</button>
            <?php if ($search !== "" || $status !== ""): ?>
                <a href="restaurants.php" class="btn outline">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (!$restaurants): ?>
            <div class="empty"><p>Tidak ada restoran yang ditemukan.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Restoran</th>
                            <th>Pemilik</th>
                            <th>Alamat</th>
                            <th>Status Restoran</th>
                            <th>Status Akun</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($restaurants as $restaurant): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($restaurant["name"]); ?></div>
                                    <div class="cell-sub">#<?= (int) $restaurant["id"]; ?> · <?= date("d M Y", strtotime($restaurant["created_at"])); ?></div>
                                </td>
                                <td>
                                    <div class="cell-title"><?= e($restaurant["owner_name"]); ?></div>
                                    <div class="cell-sub"><?= e($restaurant["owner_email"]); ?></div>
                                </td>
                                <td><?= e($restaurant["address"]); ?></td>
                                <td>
                                    <span class="status <?= e($restaurant["status"]); ?>">
                                        <?= e(strtoupper($restaurant["status"])); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="tag <?= $restaurant["account_status"] === "active" ? "ok" : "danger"; ?>">
                                        <?= e(strtoupper($restaurant["account_status"])); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="row-actions">
                                        <?php if ($restaurant["status"] !== "approved"): ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant["id"]; ?>">
                                                <input type="hidden" name="action" value="approve">
                                                <button type="submit" class="btn sm">Approve</button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($restaurant["status"] !== "rejected"): ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant["id"]; ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <button type="submit" class="btn danger sm">Reject</button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($restaurant["account_status"] === "active"): ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant["id"]; ?>">
                                                <input type="hidden" name="action" value="deactivate">
                                                <button type="submit" class="btn outline sm">Nonaktifkan</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" class="inline">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="restaurant_id" value="<?= (int) $restaurant["id"]; ?>">
                                                <input type="hidden" name="action" value="activate">
                                                <button type="submit" class="btn outline sm">Aktifkan</button>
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
                        ?>
                        <a href="restaurants.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
