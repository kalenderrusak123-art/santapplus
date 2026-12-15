<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("user");

$userName = $_SESSION["user"]["name"];
$userId   = (int) $_SESSION["user"]["id"];

$search   = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");
$perPage  = 12;
$page     = max(1, (int) ($_GET["page"] ?? 1));

try {
    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM foods
         INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
         WHERE foods.status = 'active'
           AND foods.available_quantity > 0
           AND foods.pickup_end > NOW()
           AND restaurants.status = 'approved'"
    );
    $activeFoods = (int) $stmt->fetch()["total"];

    $stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM reservations WHERE user_id = ?");
    $stmt->execute([$userId]);
    $totalReservations = (int) $stmt->fetch()["total"];

    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(quantity), 0) AS total
         FROM reservations
         WHERE user_id = ? AND status = 'picked_up'"
    );
    $stmt->execute([$userId]);
    $rescuedFood = (int) $stmt->fetch()["total"];

    $categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();

    $where = "WHERE foods.status = 'active'
              AND foods.available_quantity > 0
              AND foods.pickup_end > NOW()
              AND restaurants.status = 'approved'";
    $params = [];

    if ($search !== "") {
        $where .= " AND (foods.name LIKE ? OR restaurants.name LIKE ? OR foods.description LIKE ?)";
        array_push($params, "%$search%", "%$search%", "%$search%");
    }
    if ($category !== "" && ctype_digit($category)) {
        $where .= " AND foods.category_id = ?";
        $params[] = (int) $category;
    }

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM foods
         INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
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
        "SELECT foods.*, restaurants.name AS restaurant_name, categories.name AS category_name
         FROM foods
         INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
         LEFT JOIN categories ON foods.category_id = categories.id
         $where
         ORDER BY foods.created_at DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $foods = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}

$base = "../";
$pageTitle = "Dashboard";
include "../partials/header.php";
?>

<main class="container">
    <section class="page-head">
        <h1>Halo, <?= e($userName); ?></h1>
        <p>Temukan makanan surplus dan bantu mengurangi makanan yang terbuang.</p>
    </section>

    <section class="stats">
        <div class="stat-card">
            <div class="stat-label">Makanan tersedia</div>
            <div class="stat-value"><?= $activeFoods; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Reservasi saya</div>
            <div class="stat-value"><?= $totalReservations; ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Porsi terselamatkan</div>
            <div class="stat-value"><?= $rescuedFood; ?></div>
        </div>
    </section>

    <section>
        <h2 class="section-title">Makanan surplus tersedia</h2>

        <form method="GET" class="filter-bar">
            <input type="text" name="search" value="<?= e($search); ?>" placeholder="Cari makanan atau restoran...">
            <select name="category">
                <option value="">Semua Kategori</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int) $c["id"]; ?>" <?= (string) $category === (string) $c["id"] ? "selected" : ""; ?>>
                        <?= e($c["name"]); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn">Cari</button>
            <?php if ($search !== "" || $category !== ""): ?>
                <a href="dashboard.php" class="btn outline">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (count($foods) > 0): ?>
            <div class="grid">
                <?php foreach ($foods as $food): ?>
                    <article class="card food">
                        <?php if (!empty($food["image"])): ?>
                            <?php $imgSrc = str_starts_with($food["image"], "http") ? $food["image"] : "../" . ltrim($food["image"], "/"); ?>
                            <img src="<?= e($imgSrc); ?>" alt="<?= e($food["name"]); ?>">
                        <?php else: ?>
                            <div class="noimg"><?= foodPlaceholderSvg(); ?></div>
                        <?php endif; ?>
                        <div class="body">
                            <div class="food-top-row">
                                <span class="muted"><?= e($food["category_name"] ?? "Lainnya"); ?></span>
                                <?php if ($food["method"] === "free"): ?>
                                    <span class="badge-save">Gratis</span>
                                <?php endif; ?>
                            </div>
                            <h3><?= e($food["name"]); ?></h3>
                            <div class="food-meta">
                                <span><?= e($food["restaurant_name"]); ?></span>
                                <span>Tersedia <?= (int) $food["available_quantity"]; ?> porsi · s/d <?= date("H:i", strtotime($food["pickup_end"])); ?></span>
                            </div>
                            <div class="food-foot">
                                <div class="price">
                                    <?= $food["method"] === "free" ? "Gratis" : "Rp " . number_format((float) $food["rescue_price"], 0, ",", "."); ?>
                                </div>
                                <a class="btn outline sm" href="detail.php?id=<?= (int) $food["id"]; ?>">Lihat</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination" aria-label="Navigasi halaman">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php
                        $q = ["page" => $i];
                        if ($search !== "") {
                            $q["search"] = $search;
                        }
                        if ($category !== "") {
                            $q["category"] = $category;
                        }
                        ?>
                        <a href="dashboard.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty">
                <h3>Belum ada makanan surplus</h3>
                <p>Tidak ada makanan surplus yang cocok saat ini.</p>
                <?php if ($search !== "" || $category !== ""): ?>
                    <a href="dashboard.php" class="btn">Lihat semua</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
