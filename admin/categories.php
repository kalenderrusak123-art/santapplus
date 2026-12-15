<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$success = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();
    $action = $_POST["action"] ?? "";
    $name   = trim($_POST["name"] ?? "");
    $catId  = (int) ($_POST["category_id"] ?? 0);

    try {
        if ($action === "create") {
            if ($name === "" || strlen($name) > 100) {
                throw new Exception("Nama kategori wajib diisi (maks 100 karakter).");
            }
            $chk = $pdo->prepare("SELECT id FROM categories WHERE name = ? LIMIT 1");
            $chk->execute([$name]);
            if ($chk->fetch()) {
                throw new Exception("Kategori sudah ada.");
            }
            $pdo->prepare("INSERT INTO categories (name) VALUES (?)")->execute([$name]);
            $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'category_created', ?)")
                ->execute([$_SESSION["user"]["id"], "Menambahkan kategori: " . $name]);
            header("Location: categories.php?success=" . urlencode("Kategori berhasil ditambahkan."));
            exit;
        }

        if ($action === "delete" && $catId > 0) {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM foods WHERE category_id = ?");
            $chk->execute([$catId]);
            if ((int) $chk->fetchColumn() > 0) {
                throw new Exception("Kategori tidak dapat dihapus karena masih digunakan oleh makanan.");
            }
            $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$catId]);
            $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'category_deleted', ?)")
                ->execute([$_SESSION["user"]["id"], "Menghapus kategori #" . $catId]);
            header("Location: categories.php?success=" . urlencode("Kategori berhasil dihapus."));
            exit;
        }

        throw new Exception("Aksi tidak valid.");
    } catch (Throwable $e) {
        header("Location: categories.php?error=" . urlencode($e->getMessage()));
        exit;
    }
}

$categories = $pdo->query(
    "SELECT c.*, COUNT(f.id) AS total_foods
     FROM categories c
     LEFT JOIN foods f ON f.category_id = c.id
     GROUP BY c.id, c.name, c.created_at
     ORDER BY c.name ASC"
)->fetchAll();

$base = "../";
$pageTitle = "Manajemen Kategori";
include "../partials/header.php";
?>

<main class="container w-md">
    <div class="page-head">
        <h1>Manajemen Kategori</h1>
        <p>Kelola kategori makanan yang tersedia di SANTAP+.</p>
    </div>

    <?php if ($success !== ""): ?>
        <div class="alert success"><?= e($success); ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-head">
            <h2>Tambah Kategori Baru</h2>
        </div>
        <form method="POST" class="filter-bar">
            <?= csrfField(); ?>
            <input type="hidden" name="action" value="create">
            <input type="text" name="name" maxlength="100" placeholder="Nama kategori (misal: Makanan Berat, Roti & Kue)" required>
            <button type="submit" class="btn">+ Tambah</button>
        </form>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Daftar Kategori (<?= count($categories); ?>)</h2>
        </div>

        <?php if (empty($categories)): ?>
            <div class="empty"><p>Belum ada kategori.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Nama Kategori</th>
                            <th>Jumlah Makanan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr>
                                <td><div class="cell-title"><?= e($cat["name"]); ?></div></td>
                                <td><?= (int) $cat["total_foods"]; ?> makanan</td>
                                <td>
                                    <?php if ((int) $cat["total_foods"] === 0): ?>
                                        <form method="POST" class="inline" onsubmit="return confirm('Hapus kategori ini?');">
                                            <?= csrfField(); ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="category_id" value="<?= (int) $cat["id"]; ?>">
                                            <button type="submit" class="btn danger sm">Hapus</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted">Sedang dipakai</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
