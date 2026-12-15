<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = (int) $_SESSION["user"]["id"];

$message = "";
$messageType = "";
$editMode = false;
$food = null;
$editId = isset($_GET["edit"]) ? (int) $_GET["edit"] : 0;

try {
    $stmt = $pdo->prepare("SELECT * FROM restaurants WHERE user_id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Data restoran tidak ditemukan.");
    }
    if ($restaurant["status"] !== "approved") {
        die("Restoran kamu belum disetujui oleh admin.");
    }
} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}

if ($editId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM foods WHERE id = ? AND restaurant_id = ? LIMIT 1");
        $stmt->execute([$editId, $restaurant["id"]]);
        $food = $stmt->fetch();

        if (!$food) {
            die("Makanan tidak ditemukan atau bukan milik restoran kamu.");
        }
        $editMode = true;
    } catch (PDOException $e) {
        die("Gagal mengambil data makanan.");
    }
}

try {
    $categories = $pdo->query("SELECT * FROM categories ORDER BY name ASC")->fetchAll();
} catch (PDOException $e) {
    die("Gagal mengambil kategori.");
}

function handleFoodImageUpload(?array $file, ?string $existingPath = null): ?string
{
    if (!$file || ($file["error"] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return $existingPath;
    }
    if ($file["error"] !== UPLOAD_ERR_OK) {
        throw new Exception("Gagal mengunggah gambar.");
    }
    if ($file["size"] > 2 * 1024 * 1024) {
        throw new Exception("Ukuran gambar maksimal 2 MB.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"]);
    $allowed = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/webp" => "webp",
    ];
    if (!isset($allowed[$mime])) {
        throw new Exception("Format gambar harus JPG, PNG, atau WEBP.");
    }

    $uploadDir = dirname(__DIR__) . "/assets/uploads/foods";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $filename = "food_" . bin2hex(random_bytes(8)) . "." . $allowed[$mime];
    $destPath = $uploadDir . "/" . $filename;
    if (!move_uploaded_file($file["tmp_name"], $destPath)) {
        throw new Exception("Tidak dapat menyimpan file gambar.");
    }

    return "assets/uploads/foods/" . $filename;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $name          = trim($_POST["name"] ?? "");
    $description   = trim($_POST["description"] ?? "");
    $categoryId    = $_POST["category_id"] ?? null;
    $originalPrice = (float) ($_POST["original_price"] ?? 0);
    $rescuePrice   = (float) ($_POST["rescue_price"] ?? 0);
    $quantity      = (int) ($_POST["quantity"] ?? 0);
    $method        = $_POST["method"] ?? "free";
    $pickupStart   = $_POST["pickup_start"] ?? "";
    $pickupEnd     = $_POST["pickup_end"] ?? "";
    $suitable      = isset($_POST["suitable"]) ? 1 : 0;

    if ($name === "" || $quantity <= 0 || $pickupStart === "" || $pickupEnd === "") {
        $message = "Nama, jumlah, dan waktu pickup wajib diisi.";
        $messageType = "error";
    } elseif (!in_array($method, ["free", "paid"], true)) {
        $message = "Metode makanan tidak valid.";
        $messageType = "error";
    } elseif ($originalPrice < 0 || $rescuePrice < 0) {
        $message = "Harga tidak boleh bernilai negatif.";
        $messageType = "error";
    } elseif ($method === "paid" && $rescuePrice <= 0) {
        $message = "Harga rescue harus lebih dari 0.";
        $messageType = "error";
    } elseif ($method === "paid" && $originalPrice > 0 && $rescuePrice > $originalPrice) {
        $message = "Harga rescue tidak boleh lebih besar dari harga normal.";
        $messageType = "error";
    } elseif (strtotime($pickupEnd) <= strtotime($pickupStart)) {
        $message = "Waktu selesai pickup harus setelah waktu mulai.";
        $messageType = "error";
    } elseif (!$editMode && strtotime($pickupEnd) <= time()) {
        $message = "Batas waktu pickup harus di masa mendatang.";
        $messageType = "error";
    } else {
        try {
            $imagePath = handleFoodImageUpload($_FILES["image"] ?? null, $food["image"] ?? null);

            if ($editMode) {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("SELECT * FROM foods WHERE id = ? AND restaurant_id = ? FOR UPDATE");
                $stmt->execute([$editId, $restaurant["id"]]);
                $currentFood = $stmt->fetch();

                if (!$currentFood) {
                    throw new Exception("Makanan tidak ditemukan.");
                }

                $usedQuantity = (int) $currentFood["quantity"] - (int) $currentFood["available_quantity"];
                if ($quantity < $usedQuantity) {
                    throw new Exception("Jumlah makanan tidak boleh lebih kecil dari " . $usedQuantity . " porsi yang sudah dipesan.");
                }

                $newAvailableQuantity = $quantity - $usedQuantity;

                if ($currentFood["status"] === "closed") {
                    $newStatus = strtotime($pickupEnd) <= time() ? "expired" : "closed";
                } elseif ($newAvailableQuantity <= 0) {
                    $newStatus = "sold_out";
                } elseif (strtotime($pickupEnd) <= time()) {
                    $newStatus = "expired";
                } else {
                    $newStatus = "active";
                }

                $stmt = $pdo->prepare(
                    "UPDATE foods
                     SET category_id = ?, name = ?, description = ?, image = ?,
                         original_price = ?, rescue_price = ?, quantity = ?, available_quantity = ?,
                         method = ?, pickup_start = ?, pickup_end = ?, suitable = ?, status = ?
                     WHERE id = ? AND restaurant_id = ?"
                );
                $stmt->execute([
                    $categoryId !== "" ? $categoryId : null,
                    $name,
                    $description,
                    $imagePath,
                    $originalPrice,
                    $method === "paid" ? $rescuePrice : 0,
                    $quantity,
                    $newAvailableQuantity,
                    $method,
                    $pickupStart,
                    $pickupEnd,
                    $suitable,
                    $newStatus,
                    $editId,
                    $restaurant["id"],
                ]);

                $pdo->commit();

                $message = "Makanan berhasil diperbarui.";
                $messageType = "success";

                $stmt = $pdo->prepare("SELECT * FROM foods WHERE id = ? AND restaurant_id = ? LIMIT 1");
                $stmt->execute([$editId, $restaurant["id"]]);
                $food = $stmt->fetch();
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO foods (
                        restaurant_id, category_id, name, description, image,
                        original_price, rescue_price, quantity, available_quantity,
                        method, pickup_start, pickup_end, suitable, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')"
                );
                $stmt->execute([
                    $restaurant["id"],
                    $categoryId !== "" ? $categoryId : null,
                    $name,
                    $description,
                    $imagePath,
                    $originalPrice,
                    $method === "paid" ? $rescuePrice : 0,
                    $quantity,
                    $quantity,
                    $method,
                    $pickupStart,
                    $pickupEnd,
                    $suitable,
                ]);

                $message = "Makanan berhasil ditambahkan.";
                $messageType = "success";
                $_POST = [];
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("SANTAP+ food_create DB error: " . $e->getMessage());
            $message = "Terjadi kesalahan database saat menyimpan makanan.";
            $messageType = "error";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = $e->getMessage();
            $messageType = "error";
        }
    }
}

if ($editMode && $food) {
    $formName          = $_POST["name"] ?? $food["name"];
    $formDescription   = $_POST["description"] ?? $food["description"];
    $formCategory      = $_POST["category_id"] ?? $food["category_id"];
    $formOriginalPrice = $_POST["original_price"] ?? $food["original_price"];
    $formRescuePrice   = $_POST["rescue_price"] ?? $food["rescue_price"];
    $formQuantity      = $_POST["quantity"] ?? $food["quantity"];
    $formMethod        = $_POST["method"] ?? $food["method"];
    $formPickupStart   = $_POST["pickup_start"] ?? date("Y-m-d\TH:i", strtotime($food["pickup_start"]));
    $formPickupEnd     = $_POST["pickup_end"] ?? date("Y-m-d\TH:i", strtotime($food["pickup_end"]));
    $formSuitable      = $_SERVER["REQUEST_METHOD"] === "POST" ? (isset($_POST["suitable"]) ? 1 : 0) : (int) $food["suitable"];
} else {
    $formName          = $_POST["name"] ?? "";
    $formDescription   = $_POST["description"] ?? "";
    $formCategory      = $_POST["category_id"] ?? "";
    $formOriginalPrice = $_POST["original_price"] ?? "0";
    $formRescuePrice   = $_POST["rescue_price"] ?? "0";
    $formQuantity      = $_POST["quantity"] ?? "";
    $formMethod        = $_POST["method"] ?? "free";
    $formPickupStart   = $_POST["pickup_start"] ?? "";
    $formPickupEnd     = $_POST["pickup_end"] ?? "";
    $formSuitable      = $_SERVER["REQUEST_METHOD"] === "POST" ? (isset($_POST["suitable"]) ? 1 : 0) : 1;
}

$base = "../";
$pageTitle = $editMode ? "Edit Makanan" : "Tambah Makanan";
include "../partials/header.php";
?>

<main class="container w-md">
    <a href="dashboard.php" class="back"><?= icon("arrow-left") ?> Kembali ke Dashboard</a>

    <div class="card">
        <h1><?= $editMode ? "Edit Makanan" : "Tambah Makanan Surplus"; ?></h1>
        <p class="description">
            <?= $editMode
                ? "Perbarui informasi makanan surplus yang sudah terdaftar."
                : "Bagikan makanan berlebih dari restoran kamu agar bisa diselamatkan."; ?>
        </p>

        <?php if ($editMode): ?>
            <div class="callout note">
                <strong>Mode Edit</strong><br>
                Data makanan akan diperbarui tanpa menghilangkan reservasi yang sudah dibuat.
            </div>
        <?php endif; ?>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType); ?>"><?= e($message); ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <?= csrfField(); ?>

            <label for="f_name">Nama makanan</label>
            <input type="text" id="f_name" name="name" placeholder="Contoh: Nasi Ayam" value="<?= e($formName); ?>" required>

            <label for="f_description">Deskripsi</label>
            <textarea id="f_description" name="description" placeholder="Jelaskan makanan secara singkat..."><?= e($formDescription); ?></textarea>

            <label for="f_image">Foto makanan (opsional, JPG/PNG/WEBP maks 2 MB)</label>
            <?php if ($editMode && !empty($food["image"])): ?>
                <?php $imgSrc = str_starts_with($food["image"], "http") ? $food["image"] : "../" . ltrim($food["image"], "/"); ?>
                <div class="thumb-preview">
                    <img src="<?= e($imgSrc); ?>" alt="Foto saat ini" class="food-thumb">
                    <small class="muted">Foto saat ini</small>
                </div>
            <?php endif; ?>
            <input type="file" id="f_image" name="image" accept="image/jpeg,image/png,image/webp">

            <label for="f_category_id">Kategori</label>
            <select id="f_category_id" name="category_id">
                <option value="">Pilih kategori</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= e($category["id"]); ?>" <?= (string) $formCategory === (string) $category["id"] ? "selected" : ""; ?>>
                        <?= e($category["name"]); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <div class="form-row">
                <div>
                    <label for="f_original_price">Harga normal</label>
                    <input type="number" id="f_original_price" name="original_price" min="0" step="100" value="<?= e($formOriginalPrice); ?>">
                </div>
                <div>
                    <label for="f_rescue_price">Harga rescue</label>
                    <input type="number" id="f_rescue_price" name="rescue_price" min="0" step="100" value="<?= e($formRescuePrice); ?>">
                </div>
            </div>

            <label>Metode makanan</label>
            <div class="method">
                <label>
                    <input type="radio" name="method" value="free" <?= $formMethod === "free" ? "checked" : ""; ?>>
                    Gratis
                </label>
                <label>
                    <input type="radio" name="method" value="paid" <?= $formMethod === "paid" ? "checked" : ""; ?>>
                    Harga Rescue (Berbayar)
                </label>
            </div>

            <label for="f_quantity">Jumlah porsi</label>
            <input type="number" id="f_quantity" name="quantity" min="1" value="<?= e($formQuantity); ?>" required>

            <div class="form-row">
                <div>
                    <label for="f_pickup_start">Mulai pickup</label>
                    <input type="datetime-local" id="f_pickup_start" name="pickup_start" value="<?= e($formPickupStart); ?>" required>
                </div>
                <div>
                    <label for="f_pickup_end">Batas pickup</label>
                    <input type="datetime-local" id="f_pickup_end" name="pickup_end" value="<?= e($formPickupEnd); ?>" required>
                </div>
            </div>

            <div class="checkbox">
                <input type="checkbox" id="f_suitable" name="suitable" value="1" <?= $formSuitable ? "checked" : ""; ?>>
                <label for="f_suitable">Makanan ini masih layak konsumsi, higienis, dan aman untuk dibagikan.</label>
            </div>

            <button type="submit" class="btn block"><?= $editMode ? "Simpan Perubahan" : "Simpan Makanan"; ?></button>
        </form>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
