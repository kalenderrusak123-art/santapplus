<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = (int) $_SESSION["user"]["id"];

$success = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

$perPage = 10;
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
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM foods WHERE restaurant_id = ?");
    $stmt->execute([$restaurant["id"]]);
    $totalFoods = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM foods
         WHERE restaurant_id = ? AND status = 'active' AND available_quantity > 0 AND pickup_end > NOW()"
    );
    $stmt->execute([$restaurant["id"]]);
    $activeFoods = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM reservations r
         INNER JOIN foods f ON r.food_id = f.id
         WHERE f.restaurant_id = ?"
    );
    $stmt->execute([$restaurant["id"]]);
    $totalReservations = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.quantity), 0) FROM reservations r
         INNER JOIN foods f ON r.food_id = f.id
         WHERE f.restaurant_id = ? AND r.status = 'picked_up'"
    );
    $stmt->execute([$restaurant["id"]]);
    $rescuedPortions = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(r.total_price), 0) FROM reservations r
         INNER JOIN foods f ON r.food_id = f.id
         WHERE f.restaurant_id = ? AND r.status = 'picked_up'"
    );
    $stmt->execute([$restaurant["id"]]);
    $revenue = (float) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(available_quantity), 0) FROM foods
         WHERE restaurant_id = ? AND status = 'active' AND pickup_end > NOW()"
    );
    $stmt->execute([$restaurant["id"]]);
    $activeStock = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $totalFoods = 0;
    $activeFoods = 0;
    $totalReservations = 0;
    $rescuedPortions = 0;
    $revenue = 0;
    $activeStock = 0;
}

$totalPages = max(1, (int) ceil($totalFoods / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

try {
    $stmt = $pdo->prepare(
        "SELECT foods.*, categories.name AS category_name
         FROM foods
         LEFT JOIN categories ON foods.category_id = categories.id
         WHERE foods.restaurant_id = ?
         ORDER BY foods.created_at DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute([$restaurant["id"]]);
    $foods = $stmt->fetchAll();
} catch (PDOException $e) {
    $foods = [];
}

function foodStatusLabel($status)
{
    return match ($status) {
        "active"   => "Aktif",
        "sold_out" => "Habis",
        "expired"  => "Kedaluwarsa",
        "closed"   => "Ditutup",
        default    => ucfirst($status),
    };
}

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

$restaurantStatusLabel = match ($restaurant["status"]) {
    "approved" => "● Restoran Disetujui",
    "pending"  => "● Menunggu Persetujuan Admin",
    "rejected" => "● Pengajuan Ditolak",
    default    => ucfirst($restaurant["status"]),
};

$base = "../";
$pageTitle = "Dashboard Restoran";
include "../partials/header.php";
?>

<main class="container">
    <?php if ($success === "food_closed"): ?>
        <div class="alert success">Makanan berhasil ditutup.</div>
    <?php elseif ($success === "food_reopened"): ?>
        <div class="alert success">Makanan berhasil dibuka kembali.</div>
    <?php elseif ($success === "food_deleted"): ?>
        <div class="alert success">Makanan berhasil dihapus.</div>
    <?php elseif ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <?php if ($restaurant["status"] === "pending"): ?>
        <div class="alert warning">
            Restoran kamu sedang menunggu persetujuan admin. Lengkapi <a href="profile.php">Profil Restoran</a> agar proses peninjauan lebih cepat.
        </div>
    <?php elseif ($restaurant["status"] === "rejected"): ?>
        <div class="alert error">
            Pengajuan restoran kamu ditolak oleh admin. Silakan periksa <a href="profile.php">Profil Restoran</a> atau hubungi admin.
        </div>
    <?php endif; ?>

    <div class="page-head">
        <h1>Halo, <?= e($restaurant["name"]); ?></h1>
        <p>Kelola makanan surplus dan pantau aktivitas restoran kamu.</p>
        <span class="status <?= e($restaurant["status"]); ?>"><?= e($restaurantStatusLabel); ?></span>
    </div>

    <section class="stats cols-4">
        <div class="stat-card">
            <div class="stat-label">Total makanan</div>
            <div class="stat-value"><?= $totalFoods; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Makanan aktif</div>
            <div class="stat-value"><?= $activeFoods; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total reservasi</div>
            <div class="stat-value"><?= $totalReservations; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Porsi terselamatkan</div>
            <div class="stat-value"><?= $rescuedPortions; ?></div>
        </div>
    </section>

    <div class="banner">
        <div>
            <strong><?= $activeStock; ?> porsi tersedia</strong>
            <span>Total stok makanan aktif yang masih dapat diselamatkan.</span>
        </div>
        <div>
            <span>Total pendapatan pickup:</span>
            <strong>Rp <?= number_format($revenue, 0, ",", "."); ?></strong>
        </div>
    </div>

    <section class="panel">
        <div class="panel-head">
            <h2>Makanan Saya</h2>
            <?php if ($restaurant["status"] === "approved"): ?>
                <a href="food_create.php" class="btn">+ Tambah Makanan</a>
            <?php endif; ?>
        </div>

        <?php if (empty($foods)): ?>
            <div class="empty">
                <p>Belum ada makanan yang ditambahkan.</p>
                <?php if ($restaurant["status"] === "approved"): ?>
                    <a class="btn" href="food_create.php">Tambahkan makanan pertama</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Makanan</th>
                            <th>Harga</th>
                            <th>Stok</th>
                            <th>Pickup</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($foods as $food): ?>
                            <?php
                            $quantity  = (int) $food["quantity"];
                            $available = (int) $food["available_quantity"];
                            $used      = $quantity - $available;
                            ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($food["name"]); ?></div>
                                    <div class="cell-sub"><?= e($food["category_name"] ?: "Tanpa kategori"); ?></div>
                                </td>
                                <td>
                                    <span class="price">
                                        <?= $food["method"] === "free" ? "Gratis" : "Rp " . number_format((float) $food["rescue_price"], 0, ",", "."); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="cell-title"><?= $available; ?> / <?= $quantity; ?></span>
                                    <div class="cell-sub"><?= $used; ?> dipesan</div>
                                </td>
                                <td>
                                    <?= date("d M Y", strtotime($food["pickup_end"])); ?>
                                    <br>
                                    <span class="cell-sub">sampai <?= date("H:i", strtotime($food["pickup_end"])); ?></span>
                                </td>
                                <td>
                                    <span class="status <?= e(foodStatusClass($food["status"])); ?>">
                                        <?= e(foodStatusLabel($food["status"])); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="row-actions">
                                        <a class="btn outline sm" href="food_create.php?edit=<?= (int) $food["id"]; ?>">Edit</a>

                                        <?php if ($food["status"] === "active"): ?>
                                            <form method="POST" action="food_action.php" onsubmit="return confirm('Tutup makanan ini?');">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="food_id" value="<?= (int) $food["id"]; ?>">
                                                <input type="hidden" name="action" value="close">
                                                <button type="submit" class="btn danger sm">Tutup</button>
                                            </form>
                                        <?php elseif ($food["status"] === "closed"): ?>
                                            <form method="POST" action="food_action.php" onsubmit="return confirm('Buka kembali makanan ini?');">
                                                <?= csrfField(); ?>
                                                <input type="hidden" name="food_id" value="<?= (int) $food["id"]; ?>">
                                                <input type="hidden" name="action" value="reopen">
                                                <button type="submit" class="btn sm">Buka Kembali</button>
                                            </form>
                                        <?php endif; ?>

                                        <form method="POST" action="food_action.php" onsubmit="return confirm('Hapus makanan ini secara permanen?');">
                                            <?= csrfField(); ?>
                                            <input type="hidden" name="food_id" value="<?= (int) $food["id"]; ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button type="submit" class="btn outline sm">Hapus</button>
                                        </form>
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
                        <a href="dashboard.php?page=<?= $i; ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="stat-card wide">
        <div class="stat-label">Pendapatan dari makanan yang sudah di-pickup</div>
        <div class="stat-value">Rp <?= number_format($revenue, 0, ",", "."); ?></div>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
