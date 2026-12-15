<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("user");

$userId = (int) $_SESSION["user"]["id"];
$message = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();
    $foodId = (int) ($_POST["food_id"] ?? 0);
    if ($foodId > 0) {
        $stmt = $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND food_id = ?");
        $stmt->execute([$userId, $foodId]);
        header("Location: favorites.php?success=" . urlencode("Makanan dihapus dari favorit."));
        exit;
    }
}

try {
    $stmt = $pdo->prepare(
        "SELECT
            foods.*,
            restaurants.name AS restaurant_name,
            restaurants.address AS restaurant_address,
            categories.name AS category_name
         FROM favorites
         INNER JOIN foods ON favorites.food_id = foods.id
         INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
         LEFT JOIN categories ON foods.category_id = categories.id
         WHERE favorites.user_id = ?
         ORDER BY favorites.created_at DESC"
    );
    $stmt->execute([$userId]);
    $favorites = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}

$base = "../";
$pageTitle = "Favorit Saya";
include "../partials/header.php";
?>

<main class="container">
    <section class="page-head">
        <h1>Makanan Favorit</h1>
        <p>Daftar makanan surplus yang kamu simpan untuk dipantau.</p>
    </section>

    <?php if ($message !== ""): ?>
        <div class="alert success"><?= e($message); ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <?php if (count($favorites) > 0): ?>
        <div class="grid">
            <?php foreach ($favorites as $food): ?>
                <article class="card food">
                    <?php if (!empty($food["image"])): ?>
                        <?php $imgSrc = str_starts_with($food["image"], "http") ? $food["image"] : "../" . ltrim($food["image"], "/"); ?>
                        <img src="<?= e($imgSrc); ?>" alt="<?= e($food["name"]); ?>">
                    <?php else: ?>
                        <div class="noimg"><?= foodPlaceholderSvg(); ?></div>
                    <?php endif; ?>
                    <div class="body">
                        <span class="muted"><?= e($food["category_name"] ?? "Lainnya"); ?></span>
                        <h3><?= e($food["name"]); ?></h3>
                        <span class="restaurant"><?= e($food["restaurant_name"]); ?></span>
                        <small>Sisa <?= (int) $food["available_quantity"]; ?> porsi · <?= e(strtoupper($food["status"])); ?></small>
                        <div class="price">
                            <?= $food["method"] === "free" ? "Gratis" : "Rp " . number_format((float) $food["rescue_price"], 0, ",", "."); ?>
                        </div>
                        <div class="row-actions card-actions">
                            <a class="btn outline sm" href="detail.php?id=<?= (int) $food["id"]; ?>">Lihat detail</a>
                            <form method="POST" class="inline">
                                <?= csrfField(); ?>
                                <input type="hidden" name="food_id" value="<?= (int) $food["id"]; ?>">
                                <button type="submit" class="btn danger sm">Hapus</button>
                            </form>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty">
            <h3>Belum ada makanan favorit</h3>
            <p>Simpan makanan dari halaman detail agar mudah ditemukan kembali.</p>
            <a href="dashboard.php" class="btn">Cari Makanan</a>
        </div>
    <?php endif; ?>
</main>

<?php include "../partials/footer.php"; ?>
