<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$restaurantId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;

$message = "";
$messageType = "";

// Jika tidak ada ID, tampilkan daftar antrean persetujuan
if ($restaurantId <= 0) {
    try {
        $stmt = $pdo->query(
            "SELECT r.*, u.email, u.name AS owner_account_name
             FROM restaurants r
             INNER JOIN users u ON r.user_id = u.id
             WHERE r.status = 'pending'
             ORDER BY r.created_at DESC"
        );
        $pendingList = $stmt->fetchAll();
    } catch (PDOException $e) {
        die("Terjadi kesalahan database.");
    }

    $base = "../";
    $pageTitle = "Persetujuan Restoran";
    include "../partials/header.php";
    ?>
    <main class="container">
        <div class="page-head">
            <h1>Persetujuan Restoran</h1>
            <p>Daftar restoran yang menunggu peninjauan dan persetujuan admin.</p>
        </div>

        <section class="panel">
            <div class="panel-head">
                <h2>Antrean Pending (<?= count($pendingList); ?>)</h2>
                <a href="restaurants.php" class="btn outline sm">Lihat Semua Restoran</a>
            </div>

            <?php if (empty($pendingList)): ?>
                <div class="empty">
                    <h3>Tidak ada restoran pending</h3>
                    <p>Semua pengajuan restoran sudah ditinjau.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Restoran</th>
                                <th>Email</th>
                                <th>Alamat</th>
                                <th>Tanggal Daftar</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingList as $item): ?>
                                <tr>
                                    <td><div class="cell-title"><?= e($item["name"]); ?></div></td>
                                    <td><?= e($item["email"]); ?></td>
                                    <td><?= e($item["address"]); ?></td>
                                    <td><?= date("d M Y H:i", strtotime($item["created_at"])); ?></td>
                                    <td>
                                        <a class="btn sm" href="restaurant_approval.php?id=<?= (int) $item["id"]; ?>">Kelola</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
    <?php
    include "../partials/footer.php";
    exit;
}

try {
    $stmt = $pdo->prepare(
        "SELECT restaurants.*, users.email
         FROM restaurants
         INNER JOIN users ON restaurants.user_id = users.id
         WHERE restaurants.id = ?
         LIMIT 1"
    );
    $stmt->execute([$restaurantId]);
    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Restoran tidak ditemukan.");
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        verifyCsrf();
        $action = $_POST["action"] ?? "";

        if (!in_array($action, ["approve", "reject"], true)) {
            $message = "Aksi tidak valid.";
            $messageType = "error";
        } else {
            $pdo->beginTransaction();

            $newStatus = $action === "approve" ? "approved" : "rejected";
            $stmt = $pdo->prepare("UPDATE restaurants SET status = ? WHERE id = ?");
            $stmt->execute([$newStatus, $restaurantId]);

            $notifType  = $action === "approve" ? "restaurant_approved" : "restaurant_rejected";
            $notifTitle = $action === "approve" ? "Restoran Disetujui" : "Restoran Ditolak";
            $notifMsg   = $action === "approve"
                ? "Restoran Anda telah disetujui oleh admin dan sekarang dapat digunakan."
                : "Pengajuan restoran Anda ditolak oleh admin.";
            $notifLink  = $action === "approve" ? "../restaurant/dashboard.php" : "../restaurant/profile.php";

            $stmt = $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$restaurant["user_id"], $notifType, $notifTitle, $notifMsg, $notifLink]);

            $logAction = $action === "approve" ? "approve_restaurant" : "reject_restaurant";
            $logDesc   = ($action === "approve" ? "Menyetujui" : "Menolak") . " restoran: " . $restaurant["name"];
            $stmt = $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, description) VALUES (?, ?, ?)"
            );
            $stmt->execute([$_SESSION["user"]["id"], $logAction, $logDesc]);

            $pdo->commit();

            $restaurant["status"] = $newStatus;
            $message = $action === "approve" ? "Restoran berhasil disetujui." : "Restoran berhasil ditolak.";
            $messageType = "success";
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die("Terjadi kesalahan database.");
}

$base = "../";
$pageTitle = "Approval Restoran";
include "../partials/header.php";
?>

<main class="container w-sm">
    <a href="restaurant_approval.php" class="back"><?= icon("arrow-left") ?> Kembali ke Daftar Persetujuan</a>

    <div class="card">
        <h1>Approval Restoran</h1>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType); ?>"><?= e($message); ?></div>
        <?php endif; ?>

        <div class="kv-list">
            <div class="kv-row">
                <span>Nama Restoran</span>
                <strong><?= e($restaurant["name"]); ?></strong>
            </div>
            <div class="kv-row">
                <span>Email</span>
                <strong><?= e($restaurant["email"]); ?></strong>
            </div>
            <div class="kv-row">
                <span>Alamat</span>
                <strong><?= e($restaurant["address"]); ?></strong>
            </div>
            <div class="kv-row">
                <span>Nomor Telepon</span>
                <strong><?= e($restaurant["phone"] ?: "-"); ?></strong>
            </div>
            <div class="kv-row">
                <span>Terdaftar</span>
                <strong><?= date("d M Y H:i", strtotime($restaurant["created_at"])); ?></strong>
            </div>
            <div class="kv-row">
                <span>Status</span>
                <strong>
                    <span class="status <?= e($restaurant["status"]); ?>">
                        <?= e(["pending" => "Menunggu", "approved" => "Disetujui", "rejected" => "Ditolak"][$restaurant["status"]] ?? $restaurant["status"]); ?>
                    </span>
                </strong>
            </div>
        </div>

        <?php if ($restaurant["status"] === "pending"): ?>
            <div class="actions">
                <form method="POST">
                    <?= csrfField(); ?>
                    <input type="hidden" name="action" value="approve">
                    <button type="submit" class="btn block"><?= icon("check") ?> Setujui Restoran</button>
                </form>

                <form method="POST">
                    <?= csrfField(); ?>
                    <input type="hidden" name="action" value="reject">
                    <button type="submit" class="btn danger block"><?= icon("x") ?> Tolak Restoran</button>
                </form>
            </div>
        <?php else: ?>
            <div class="callout">
                Status restoran ini sudah: <strong><?= e($restaurant["status"]); ?></strong>
            </div>
        <?php endif; ?>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
