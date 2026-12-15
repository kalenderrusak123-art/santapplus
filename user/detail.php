<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

$foodId = (int) ($_GET["id"] ?? 0);
if ($foodId <= 0) {
    die("Makanan tidak ditemukan.");
}

$user = currentUser();
$isUserRole = $user && ($user["role"] === "user");

$message = "";
$messageType = "";
$reservationSuccess = $_SESSION["flash_reservation_" . $foodId] ?? null;
unset($_SESSION["flash_reservation_" . $foodId]);

if (isset($_GET["error"])) {
    $message = $_GET["error"];
    $messageType = "error";
} elseif (isset($_GET["fav"])) {
    $message = $_GET["fav"] === "added" ? "Makanan ditambahkan ke favorit." : "Makanan dihapus dari favorit.";
    $messageType = "success";
}

/*
|--------------------------------------------------------------------------
| PROSES POST (RESERVASI / FAVORIT)
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();
    roleRequired("user");

    $postAction = $_POST["action"] ?? "reserve";

    if ($postAction === "toggle_favorite") {
        try {
            $chk = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND food_id = ? LIMIT 1");
            $chk->execute([$user["id"], $foodId]);
            $existingFav = $chk->fetch();

            if ($existingFav) {
                $del = $pdo->prepare("DELETE FROM favorites WHERE id = ?");
                $del->execute([$existingFav["id"]]);
                header("Location: detail.php?id=" . $foodId . "&fav=removed");
            } else {
                $ins = $pdo->prepare("INSERT INTO favorites (user_id, food_id) VALUES (?, ?)");
                $ins->execute([$user["id"], $foodId]);
                header("Location: detail.php?id=" . $foodId . "&fav=added");
            }
            exit;
        } catch (PDOException $e) {
            header("Location: detail.php?id=" . $foodId . "&error=" . urlencode("Gagal memperbarui favorit."));
            exit;
        }
    }

    $quantity      = (int) ($_POST["quantity"] ?? 0);
    $paymentMethod = trim($_POST["payment_method"] ?? "qris_kasir");
    $note          = trim($_POST["note"] ?? "");

    if (!in_array($paymentMethod, ["qris_kasir", "tunai", "gratis"], true)) {
        $paymentMethod = "qris_kasir";
    }

    if ($quantity <= 0) {
        $message = "Jumlah makanan harus lebih dari 0.";
        $messageType = "error";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT
                    foods.*,
                    restaurants.name AS restaurant_name,
                    restaurants.address AS restaurant_address,
                    restaurants.phone AS restaurant_phone,
                    restaurants.open_hours AS restaurant_open_hours,
                    restaurants.status AS restaurant_status,
                    categories.name AS category_name
                 FROM foods
                 INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
                 LEFT JOIN categories ON foods.category_id = categories.id
                 WHERE foods.id = ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmt->execute([$foodId]);
            $food = $stmt->fetch();

            if (!$food) {
                throw new Exception("Makanan tidak ditemukan.");
            }
            if ($food["restaurant_status"] !== "approved") {
                throw new Exception("Restoran belum disetujui.");
            }
            if ($food["status"] !== "active") {
                throw new Exception("Makanan sudah tidak tersedia.");
            }

            $now = time();
            $pickupEnd = strtotime($food["pickup_end"]);
            if ($now > $pickupEnd) {
                throw new Exception("Waktu pickup sudah berakhir.");
            }

            if ($quantity > (int) $food["available_quantity"]) {
                throw new Exception("Jumlah melebihi stok yang tersedia.");
            }

            if ($food["method"] === "free") {
                $totalPrice = 0;
                $paymentMethod = "gratis";
                $paymentStatus = "paid";
            } else {
                $totalPrice = $quantity * (float) $food["rescue_price"];
                $paymentStatus = "unpaid";
            }

            // Generate pickup code unik
            $pickupCode = "";
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $candidate = "SNT-" . strtoupper(bin2hex(random_bytes(4)));
                $dup = $pdo->prepare("SELECT id FROM reservations WHERE pickup_code = ? LIMIT 1");
                $dup->execute([$candidate]);
                if (!$dup->fetch()) {
                    $pickupCode = $candidate;
                    break;
                }
            }
            if ($pickupCode === "") {
                throw new Exception("Gagal membuat kode pickup unik. Silakan coba lagi.");
            }

            $newStock = (int) $food["available_quantity"] - $quantity;
            $newStatus = $newStock <= 0 ? "sold_out" : "active";

            $updateFood = $pdo->prepare("UPDATE foods SET available_quantity = ?, status = ? WHERE id = ?");
            $updateFood->execute([$newStock, $newStatus, $foodId]);

            $insertReservation = $pdo->prepare(
                "INSERT INTO reservations
                (user_id, food_id, quantity, total_price, pickup_code, status, expires_at, payment_method, payment_status, note)
                VALUES (?, ?, ?, ?, ?, 'reserved', ?, ?, ?, ?)"
            );
            $insertReservation->execute([
                $user["id"],
                $foodId,
                $quantity,
                $totalPrice,
                $pickupCode,
                $food["pickup_end"],
                $paymentMethod,
                $paymentStatus,
                $note !== "" ? $note : null,
            ]);
            $reservationId = (int) $pdo->lastInsertId();

            $notification = $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link)
                 VALUES (?, 'reservation_success', ?, ?, ?)"
            );
            $notification->execute([
                $user["id"],
                "Reservasi berhasil",
                "Reservasi makanan " . $food["name"] . " berhasil dibuat. Kode pickup kamu: " . $pickupCode,
                "user/reservations.php",
            ]);

            $log = $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'reservation_created', ?)"
            );
            $log->execute([
                $user["id"],
                "Membuat reservasi makanan ID " . $foodId . " sebanyak " . $quantity . " porsi.",
            ]);

            $pdo->commit();

            $_SESSION["flash_reservation_" . $foodId] = [
                "id"       => $reservationId,
                "code"     => $pickupCode,
                "quantity" => $quantity,
                "total"    => $totalPrice,
            ];

            header("Location: detail.php?id=" . $foodId);
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("SANTAP+ reserve DB error: " . $e->getMessage());
            $message = "Terjadi kesalahan pada sistem. Silakan coba lagi.";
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

/*
|--------------------------------------------------------------------------
| AMBIL DATA MAKANAN
|--------------------------------------------------------------------------
*/
try {
    $stmt = $pdo->prepare(
        "SELECT
            foods.*,
            restaurants.name AS restaurant_name,
            restaurants.address AS restaurant_address,
            restaurants.phone AS restaurant_phone,
            restaurants.open_hours AS restaurant_open_hours,
            restaurants.status AS restaurant_status,
            categories.name AS category_name
         FROM foods
         INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
         LEFT JOIN categories ON foods.category_id = categories.id
         WHERE foods.id = ?
         LIMIT 1"
    );
    $stmt->execute([$foodId]);
    $food = $stmt->fetch();

    if (!$food) {
        die("Makanan tidak ditemukan.");
    }

    $isFavorite = false;
    if ($isUserRole) {
        $favStmt = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND food_id = ? LIMIT 1");
        $favStmt->execute([$user["id"], $foodId]);
        $isFavorite = (bool) $favStmt->fetch();
    }

    $revSummaryStmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_reviews, COALESCE(AVG(rating), 0) AS avg_rating
         FROM reviews WHERE food_id = ?"
    );
    $revSummaryStmt->execute([$foodId]);
    $reviewSummary = $revSummaryStmt->fetch();

    $revListStmt = $pdo->prepare(
        "SELECT rv.rating, rv.comment, rv.created_at, u.name AS user_name
         FROM reviews rv
         INNER JOIN users u ON rv.user_id = u.id
         WHERE rv.food_id = ?
         ORDER BY rv.created_at DESC
         LIMIT 5"
    );
    $revListStmt->execute([$foodId]);
    $foodReviews = $revListStmt->fetchAll();
} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}

$canReserve = true;
$currentTime = time();
$pickupStartTime = strtotime($food["pickup_start"]);
$pickupEndTime = strtotime($food["pickup_end"]);

if ($food["restaurant_status"] !== "approved" || $food["status"] !== "active" || (int) $food["available_quantity"] <= 0 || $currentTime > $pickupEndTime) {
    $canReserve = false;
}

$base = "../";
$pageTitle = $food["name"] ?? "Detail Makanan";
include "../partials/header.php";
?>

<main class="container w-md">
    <a href="<?= $isUserRole ? "dashboard.php" : "../index.php#makanan"; ?>" class="back">
        <?= icon("arrow-left") ?> Kembali
    </a>

    <div class="card detail">
        <div class="detail-hero">
            <?php if (!empty($food["image"])): ?>
                <?php $imgSrc = str_starts_with($food["image"], "http") ? $food["image"] : "../" . ltrim($food["image"], "/"); ?>
                <img src="<?= e($imgSrc); ?>" alt="<?= e($food["name"]); ?>">
            <?php else: ?>
                <?= foodPlaceholderSvg(); ?>
            <?php endif; ?>
        </div>

        <div class="detail-body">
            <?php if ($message !== ""): ?>
                <div class="alert <?= e($messageType); ?>"><?= e($message); ?></div>
            <?php endif; ?>

            <?php if ($reservationSuccess): ?>
                <div class="alert success">
                    <strong>Reservasi berhasil dibuat</strong>
                    <p>Simpan kode pickup berikut dan tunjukkan saat mengambil makanan.</p>
                    <div class="pickup-code"><?= e($reservationSuccess["code"]); ?></div>
                    <p>Jumlah: <?= (int) $reservationSuccess["quantity"]; ?> porsi</p>
                    <p>Total: <?= $reservationSuccess["total"] == 0 ? "Gratis" : "Rp " . number_format((float) $reservationSuccess["total"], 0, ",", "."); ?></p>
                    <p><a href="reservations.php">Lihat di halaman Reservasi <?= icon("arrow-right") ?></a></p>
                </div>
            <?php endif; ?>

            <div class="eyebrow"><?= e($food["category_name"] ?? "Lainnya"); ?></div>
            <h1><?= e($food["name"]); ?></h1>
            <div class="restaurant"><?= e($food["restaurant_name"]); ?></div>

            <?php if ($isUserRole): ?>
                <div class="detail-actions">
                    <form method="POST">
                        <?= csrfField(); ?>
                        <input type="hidden" name="action" value="toggle_favorite">
                        <button type="submit" class="btn outline sm">
                            <?= $isFavorite ? icon("heart", "fill") . " Tersimpan di Favorit" : icon("heart") . " Simpan ke Favorit"; ?>
                        </button>
                    </form>
                    <?php if ((int) $food["suitable"] === 1): ?>
                        <span class="tag ok">Layak Konsumsi</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <p class="description"><?= nl2br(e($food["description"] ?: "Tidak ada deskripsi.")); ?></p>

            <div class="info-grid">
                <div class="info-box">
                    <span>Stok tersedia</span>
                    <strong><?= (int) $food["available_quantity"]; ?> porsi</strong>
                </div>
                <div class="info-box">
                    <span>Metode</span>
                    <strong><?= $food["method"] === "free" ? "Gratis" : "Berbayar"; ?></strong>
                </div>
                <div class="info-box">
                    <span>Mulai pickup</span>
                    <strong><?= date("d M Y H:i", $pickupStartTime); ?></strong>
                </div>
                <div class="info-box">
                    <span>Batas pickup</span>
                    <strong><?= date("d M Y H:i", $pickupEndTime); ?></strong>
                </div>
            </div>

            <div class="price">
                <?php if ($food["method"] === "free"): ?>
                    Gratis
                <?php else: ?>
                    <?php if ((float) $food["original_price"] > (float) $food["rescue_price"]): ?>
                        <small class="muted price-strike">
                            Rp <?= number_format((float) $food["original_price"], 0, ",", "."); ?>
                        </small>
                    <?php endif; ?>
                    Rp <?= number_format((float) $food["rescue_price"], 0, ",", "."); ?> / porsi
                <?php endif; ?>
            </div>

            <?php if ($canReserve): ?>
                <?php if ($isUserRole): ?>
                    <div class="callout">
                        <h2>Ambil Makanan</h2>
                        <p>
                            <?php if ($currentTime < $pickupStartTime): ?>
                                Kamu dapat memesan sekarang dan mengambilnya mulai <?= date("d M Y H:i", $pickupStartTime); ?>.
                            <?php else: ?>
                                Pilih jumlah makanan yang ingin kamu ambil.
                            <?php endif; ?>
                        </p>

                        <form method="POST">
                            <?= csrfField(); ?>
                            <input type="hidden" name="action" value="reserve">

                            <label for="quantity">Jumlah porsi</label>
                            <input type="number" id="quantity" name="quantity" class="qty" min="1" max="<?= (int) $food["available_quantity"]; ?>" value="1" required>

                            <?php if ($food["method"] === "paid"): ?>
                                <label for="payment_method">Metode Pembayaran di Lokasi</label>
                                <select id="payment_method" name="payment_method">
                                    <option value="qris_kasir">QRIS Kasir</option>
                                    <option value="tunai">Tunai saat Pickup</option>
                                </select>
                            <?php endif; ?>

                            <label for="note">Catatan (opsional)</label>
                            <input type="text" id="note" name="note" maxlength="200" placeholder="Contoh: Ambil jam 19:00">

                            <button type="submit" class="btn">Ambil Makanan</button>
                        </form>
                    </div>
                <?php elseif (!$user): ?>
                    <div class="callout">
                        <h2>Ingin mengambil makanan ini?</h2>
                        <p>Masuk dengan akun pengguna untuk membuat reservasi.</p>
                        <a href="../auth/login.php" class="btn">Masuk untuk Reservasi</a>
                    </div>
                <?php else: ?>
                    <div class="alert warning">Hanya akun pengguna (customer) yang dapat melakukan reservasi makanan.</div>
                <?php endif; ?>
            <?php else: ?>
                <div class="alert error">
                    <?php if ($food["restaurant_status"] !== "approved"): ?>
                        Restoran belum disetujui.
                    <?php elseif ($food["status"] !== "active"): ?>
                        Makanan ini sudah tidak tersedia.
                    <?php elseif ((int) $food["available_quantity"] <= 0): ?>
                        Stok makanan sudah habis.
                    <?php elseif ($currentTime > $pickupEndTime): ?>
                        Waktu pickup sudah berakhir.
                    <?php else: ?>
                        Makanan ini belum dapat diambil.
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="divider-top">
                <h2>Informasi Restoran</h2>
                <p><strong><?= e($food["restaurant_name"]); ?></strong></p>
                <p><?= e($food["restaurant_address"]); ?></p>
                <?php if (!empty($food["restaurant_open_hours"])): ?>
                    <p class="muted">Jam buka: <?= e($food["restaurant_open_hours"]); ?></p>
                <?php endif; ?>
                <?php if (!empty($food["restaurant_phone"])): ?>
                    <p><?= e($food["restaurant_phone"]); ?></p>
                <?php endif; ?>
            </div>

            <div class="divider-top">
                <h2>Ulasan Pelanggan</h2>
                <?php if ((int) ($reviewSummary["total_reviews"] ?? 0) > 0): ?>
                    <p class="muted">
                        <span class="rating-badge"><?= icon("star", "fill"); ?> <?= number_format((float) $reviewSummary["avg_rating"], 1, ",", "."); ?></span>
                        dari <?= (int) $reviewSummary["total_reviews"]; ?> ulasan
                    </p>
                    <div class="review-list">
                        <?php foreach ($foodReviews as $rev): ?>
                            <div class="review-item">
                                <div class="review-head">
                                    <strong><?= e($rev["user_name"]); ?></strong>
                                    <span class="rating-badge"><?= stars((int) $rev["rating"]); ?></span>
                                </div>
                                <?php if (!empty($rev["comment"])): ?>
                                    <p class="notification-message"><?= e($rev["comment"]); ?></p>
                                <?php endif; ?>
                                <div class="notification-date"><?= date("d M Y", strtotime($rev["created_at"])); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="muted">Belum ada ulasan untuk makanan ini.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
