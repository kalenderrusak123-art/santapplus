<?php
require_once "config/database.php";

$search   = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");
$perPage  = 12;
$page     = max(1, (int) ($_GET["page"] ?? 1));

$foods = [];
$categories = [];
$totalRows = 0;
$totalPages = 1;
$heroStats = ["active_foods" => 0, "restaurants" => 0, "rescued" => 0];

try {
    $heroStats["active_foods"] = (int) $pdo->query(
        "SELECT COUNT(*) FROM foods f INNER JOIN restaurants r ON f.restaurant_id = r.id
         WHERE f.status = 'active' AND f.available_quantity > 0 AND r.status = 'approved' AND f.pickup_end > NOW()"
    )->fetchColumn();
    $heroStats["restaurants"] = (int) $pdo->query(
        "SELECT COUNT(*) FROM restaurants WHERE status = 'approved'"
    )->fetchColumn();
    $heroStats["rescued"] = (int) $pdo->query(
        "SELECT COALESCE(SUM(quantity), 0) FROM reservations WHERE status = 'picked_up'"
    )->fetchColumn();

    $categories = $pdo->query("SELECT * FROM categories ORDER BY name")->fetchAll();

    $where = "WHERE foods.status = 'active'
              AND foods.available_quantity > 0
              AND restaurants.status = 'approved'
              AND foods.pickup_end > NOW()";
    $params = [];

    if ($search !== "") {
        $where .= " AND (foods.name LIKE ? OR restaurants.name LIKE ? OR foods.description LIKE ?)";
        array_push($params, "%$search%", "%$search%", "%$search%");
    }
    if ($category !== "" && ctype_digit($category)) {
        $where .= " AND categories.id = ?";
        $params[] = (int) $category;
    }

    $countSql = "SELECT COUNT(*)
                 FROM foods
                 INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
                 LEFT JOIN categories ON foods.category_id = categories.id
                 $where";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT foods.*, restaurants.name AS restaurant_name,
                   restaurants.address AS restaurant_address,
                   categories.name AS category_name
            FROM foods
            INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
            LEFT JOIN categories ON foods.category_id = categories.id
            $where
            ORDER BY foods.created_at DESC
            LIMIT $perPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $foods = $stmt->fetchAll();
} catch (PDOException $e) {
    // halaman tetap tampil, hanya daftar makanan yang kosong
}

$base = "";
$pageTitle = "Selamatkan Makanan";
include "partials/header.php";
?>

<section class="hero">
    <div class="container">
        <h1>Makanan berlebih tidak harus berakhir di tempat sampah.</h1>
        <p>SANTAP+ menghubungkan restoran yang punya makanan surplus dengan orang yang mau mengambilnya, gratis atau dengan harga rescue.</p>

        <form method="GET" action="index.php#makanan">
            <?php if ($category !== ""): ?>
                <input type="hidden" name="category" value="<?= e($category) ?>">
            <?php endif; ?>
            <input type="text" name="search" value="<?= e($search) ?>" placeholder="Cari makanan atau restoran">
            <button class="btn" type="submit">Cari</button>
        </form>

        <div class="hero-stats">
            <div class="hero-stat">
                <strong><?= $heroStats["active_foods"] ?></strong>
                <span>Makanan tersedia</span>
            </div>
            <div class="hero-stat">
                <strong><?= $heroStats["restaurants"] ?></strong>
                <span>Restoran mitra</span>
            </div>
            <div class="hero-stat">
                <strong><?= $heroStats["rescued"] ?></strong>
                <span>Porsi terselamatkan</span>
            </div>
        </div>
    </div>
</section>

<main class="container" id="makanan">
    <h2>Makanan tersedia</h2>

    <div class="chips">
        <a href="index.php<?= $search !== "" ? "?search=" . urlencode($search) : "" ?>#makanan" class="<?= $category === "" ? "active" : "" ?>">Semua</a>
        <?php foreach ($categories as $c): ?>
            <?php
            $chipQuery = ["category" => $c["id"]];
            if ($search !== "") {
                $chipQuery["search"] = $search;
            }
            ?>
            <a href="index.php?<?= e(http_build_query($chipQuery)) ?>#makanan" class="<?= (string) $category === (string) $c["id"] ? "active" : "" ?>">
                <?= e($c["name"]) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($foods): ?>
        <div class="grid">
            <?php foreach ($foods as $f): ?>
                <article class="card food">
                    <?php if (!empty($f["image"])): ?>
                        <img src="<?= e($f["image"]) ?>" alt="<?= e($f["name"]) ?>">
                    <?php else: ?>
                        <div class="noimg"><?= foodPlaceholderSvg() ?></div>
                    <?php endif; ?>

                    <div class="body">
                        <div class="food-top-row">
                            <span class="muted"><?= e($f["category_name"] ?? "Lainnya") ?></span>
                            <?php if ($f["method"] === "free"): ?>
                                <span class="badge-save">Gratis</span>
                            <?php elseif ((float) $f["original_price"] > (float) $f["rescue_price"] && (float) $f["original_price"] > 0): ?>
                                <?php $pct = (int) round((1 - ((float) $f["rescue_price"] / (float) $f["original_price"])) * 100); ?>
                                <?php if ($pct > 0): ?>
                                    <span class="badge-save">Hemat <?= $pct ?>%</span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <h3><?= e($f["name"]) ?></h3>
                        <div class="food-meta">
                            <span><?= e($f["restaurant_name"]) ?> · <?= e($f["restaurant_address"]) ?></span>
                            <span>Sisa <?= (int) $f["available_quantity"] ?> porsi · pickup s/d <?= date("H:i", strtotime($f["pickup_end"])) ?></span>
                        </div>

                        <div class="food-foot">
                            <div class="price">
                                <?= $f["method"] === "free" ? "Gratis" : "Rp " . number_format((float) $f["rescue_price"], 0, ",", ".") ?>
                            </div>
                            <a class="btn outline sm" href="user/detail.php?id=<?= (int) $f["id"] ?>">Lihat detail</a>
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
                    <a href="index.php?<?= e(http_build_query($q)) ?>#makanan" class="<?= $i === $page ? "active" : "" ?>"><?= $i ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="card">
            <h3>Belum ada makanan yang cocok</h3>
            <p class="muted">Coba kata kunci lain atau pilih kategori berbeda.</p>
            <a class="btn" href="index.php#makanan">Lihat semua</a>
        </div>
    <?php endif; ?>

    <hr>

    <h2 id="cara-kerja">Cara kerja</h2>
    <ol class="steps">
        <li><h3>Cari</h3><p class="muted">Temukan makanan surplus dari restoran terdekat.</p></li>
        <li><h3>Reservasi</h3><p class="muted">Pilih jumlah porsi lalu buat reservasi.</p></li>
        <li><h3>Dapatkan kode</h3><p class="muted">Simpan kode pickup dari reservasimu.</p></li>
        <li><h3>Ambil</h3><p class="muted">Datang ke restoran dan tunjukkan kodenya.</p></li>
    </ol>

    <?php if (!isset($_SESSION["user"])): ?>
        <hr>
        <div class="card">
            <h2>Punya restoran?</h2>
            <p class="muted">Salurkan makanan sisa hari ini ke orang yang membutuhkan, bukan ke tempat sampah.</p>
            <a class="btn" href="auth/register.php">Daftar sebagai restoran</a>
        </div>
    <?php endif; ?>
</main>

<?php include "partials/footer.php"; ?>
