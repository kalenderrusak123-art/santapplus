<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("user");

$userId   = (int) $_SESSION["user"]["id"];
$userName = $_SESSION["user"]["name"];

$message = $_GET["success"] ?? "";
$messageType = $message !== "" ? "success" : "";
if (isset($_GET["error"])) {
    $message = $_GET["error"];
    $messageType = "error";
}

$statusFilter = $_GET["status"] ?? "";
$allowedStatuses = ["reserved", "picked_up", "cancelled", "expired"];
if ($statusFilter !== "" && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

$perPage = 10;
$page    = max(1, (int) ($_GET["page"] ?? 1));

// ==========================================
// PROSES PEMBATALAN RESERVASI
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $reservationId = (int) ($_POST["reservation_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($action === "cancel_reservation" && $reservationId > 0) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT
                    reservations.*,
                    foods.name AS food_name,
                    foods.pickup_start,
                    foods.pickup_end
                 FROM reservations
                 INNER JOIN foods ON reservations.food_id = foods.id
                 WHERE reservations.id = ?
                 AND reservations.user_id = ?
                 FOR UPDATE"
            );
            $stmt->execute([$reservationId, $userId]);
            $reservation = $stmt->fetch();

            if (!$reservation) {
                throw new Exception("Reservasi tidak ditemukan.");
            }
            if ($reservation["status"] !== "reserved") {
                throw new Exception("Reservasi ini sudah tidak dapat dibatalkan.");
            }

            if (strtotime($reservation["pickup_end"]) <= time()) {
                $stmt = $pdo->prepare("UPDATE reservations SET status = 'expired' WHERE id = ?");
                $stmt->execute([$reservationId]);
                $pdo->commit();
                header("Location: reservations.php?error=" . urlencode("Waktu pickup sudah berakhir. Reservasi menjadi kedaluwarsa."));
                exit;
            }

            // Kembalikan stok makanan & aktifkan kembali jika sebelumnya sold_out dan belum expired
            $stmt = $pdo->prepare(
                "UPDATE foods
                 SET available_quantity = available_quantity + ?,
                     status = CASE
                         WHEN status = 'sold_out' AND pickup_end > NOW() THEN 'active'
                         ELSE status
                     END
                 WHERE id = ?"
            );
            $stmt->execute([$reservation["quantity"], $reservation["food_id"]]);

            $stmt = $pdo->prepare("UPDATE reservations SET status = 'cancelled' WHERE id = ?");
            $stmt->execute([$reservationId]);

            $stmt = $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link)
                 VALUES (?, 'reservation_cancelled', 'Reservasi Dibatalkan', ?, 'user/reservations.php')"
            );
            $stmt->execute([
                $userId,
                "Reservasi makanan " . $reservation["food_name"] . " berhasil dibatalkan dan stok telah dikembalikan.",
            ]);

            $stmt = $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, description)
                 VALUES (?, 'cancel_reservation', ?)"
            );
            $stmt->execute([
                $userId,
                "Membatalkan reservasi #" . $reservationId . " untuk makanan " . $reservation["food_name"],
            ]);

            $pdo->commit();

            header("Location: reservations.php?success=" . urlencode("Reservasi berhasil dibatalkan. Stok makanan telah dikembalikan."));
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            header("Location: reservations.php?error=" . urlencode($e->getMessage()));
            exit;
        }
    }

    if ($action === "submit_review" && $reservationId > 0) {
        $rating  = (int) ($_POST["rating"] ?? 0);
        $comment = trim($_POST["comment"] ?? "");

        if ($rating < 1 || $rating > 5) {
            header("Location: reservations.php?error=" . urlencode("Rating harus antara 1 sampai 5 bintang."));
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT r.id, r.food_id, r.status, f.restaurant_id
                 FROM reservations r
                 INNER JOIN foods f ON r.food_id = f.id
                 WHERE r.id = ? AND r.user_id = ?
                 LIMIT 1"
            );
            $stmt->execute([$reservationId, $userId]);
            $resRow = $stmt->fetch();

            if (!$resRow || $resRow["status"] !== "picked_up") {
                throw new Exception("Ulasan hanya dapat diberikan untuk reservasi yang sudah diambil.");
            }

            $chk = $pdo->prepare("SELECT id FROM reviews WHERE reservation_id = ? LIMIT 1");
            $chk->execute([$reservationId]);
            if ($chk->fetch()) {
                throw new Exception("Kamu sudah memberikan ulasan untuk reservasi ini.");
            }

            $ins = $pdo->prepare(
                "INSERT INTO reviews (reservation_id, user_id, restaurant_id, food_id, rating, comment)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                $reservationId,
                $userId,
                $resRow["restaurant_id"],
                $resRow["food_id"],
                $rating,
                $comment !== "" ? $comment : null,
            ]);

            header("Location: reservations.php?success=" . urlencode("Terima kasih! Ulasan kamu telah disimpan."));
            exit;
        } catch (Throwable $e) {
            header("Location: reservations.php?error=" . urlencode($e->getMessage()));
            exit;
        }
    }
}

// ==========================================
// AMBIL DATA RESERVASI
// ==========================================
try {
    $where = "WHERE reservations.user_id = ?";
    $params = [$userId];

    if ($statusFilter !== "") {
        $where .= " AND reservations.status = ?";
        $params[] = $statusFilter;
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM reservations $where");
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT
            reservations.*,
            foods.name AS food_name,
            foods.image AS food_image,
            foods.pickup_start,
            foods.pickup_end,
            restaurants.name AS restaurant_name,
            restaurants.address AS restaurant_address,
            reviews.rating AS review_rating,
            reviews.comment AS review_comment
         FROM reservations
         INNER JOIN foods ON reservations.food_id = foods.id
         INNER JOIN restaurants ON foods.restaurant_id = restaurants.id
         LEFT JOIN reviews ON reviews.reservation_id = reservations.id
         $where
         ORDER BY reservations.reserved_at DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $reservations = $stmt->fetchAll();
} catch (PDOException $e) {
    die("Terjadi kesalahan database.");
}

function statusLabel($status)
{
    return match ($status) {
        "reserved"  => "Menunggu Pickup",
        "picked_up" => "Sudah Diambil",
        "cancelled" => "Dibatalkan",
        "expired"   => "Kedaluwarsa",
        default     => $status,
    };
}

function renderCode128Svg(string $text): string
{
    // Code 128-B local SVG generator (tanpa layanan pihak ketiga)
    $patterns = [
        "212222","222122","222221","121223","121322","131222","122213","122312","132212","221213",
        "221312","231212","112232","122132","122231","113222","123122","123221","223211","221132",
        "221231","213212","223112","312131","311222","321122","321221","312212","322112","322211",
        "212123","212321","232121","111323","131123","131321","112313","132113","132311","211313",
        "231113","231311","112133","112331","132131","113123","113321","133121","313121","211331",
        "231131","213113","213311","213131","311123","311321","331121","312113","312311","332111",
        "314111","221411","431111","111224","111422","121124","121421","141122","141221","112214",
        "112412","122114","122411","142112","142211","241211","221114","413111","241112","134111",
        "111242","121142","121241","114212","124112","124211","411212","421112","421211","212141",
        "214121","412121","111143","111341","131141","114113","114311","411113","411311","113141",
        "114131","311141","411131","211412","211214","211232","2331112",
    ];
    $codes = [104]; // Start B
    $checksum = 104;
    $len = strlen($text);
    for ($i = 0; $i < $len; $i++) {
        $val = ord($text[$i]) - 32;
        if ($val < 0 || $val > 94) {
            $val = 0;
        }
        $codes[] = $val;
        $checksum += $val * ($i + 1);
    }
    $codes[] = $checksum % 103;
    $codes[] = 106; // Stop

    $bars = "";
    $x = 0;
    foreach ($codes as $code) {
        $pat = $patterns[$code];
        for ($j = 0; $j < strlen($pat); $j++) {
            $w = (int) $pat[$j] * 2;
            if ($j % 2 === 0) {
                $bars .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="54" fill="#241b1d"/>';
            }
            $x += $w;
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $x . '" height="54" viewBox="0 0 ' . $x . ' 54" role="img" aria-label="Barcode ' . e($text) . '">' . $bars . '</svg>';
}

$base = "../";
$pageTitle = "Reservasi Saya";
include "../partials/header.php";
?>

<main class="container w-md">
    <section class="page-head">
        <h1>Reservasi Saya</h1>
        <p>Halo, <?= e($userName); ?>. Berikut daftar makanan yang pernah kamu reservasi.</p>
    </section>

    <div class="chips">
        <a href="reservations.php" class="<?= $statusFilter === "" ? "active" : ""; ?>">Semua</a>
        <a href="reservations.php?status=reserved" class="<?= $statusFilter === "reserved" ? "active" : ""; ?>">Menunggu Pickup</a>
        <a href="reservations.php?status=picked_up" class="<?= $statusFilter === "picked_up" ? "active" : ""; ?>">Sudah Diambil</a>
        <a href="reservations.php?status=cancelled" class="<?= $statusFilter === "cancelled" ? "active" : ""; ?>">Dibatalkan</a>
        <a href="reservations.php?status=expired" class="<?= $statusFilter === "expired" ? "active" : ""; ?>">Kedaluwarsa</a>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?= e($messageType); ?>"><?= e($message); ?></div>
    <?php endif; ?>

    <?php if (count($reservations) > 0): ?>
        <div class="reservation-list">
            <?php foreach ($reservations as $reservation): ?>
                <article class="reservation-card">
                    <div class="reservation-top">
                        <div>
                            <h2><?= e($reservation["food_name"]); ?></h2>
                            <div class="restaurant"><?= e($reservation["restaurant_name"]); ?></div>
                        </div>
                        <span class="status <?= e($reservation["status"]); ?>">
                            <?= e(statusLabel($reservation["status"])); ?>
                        </span>
                    </div>

                    <div class="info-grid">
                        <div class="info-box">
                            <small>Jumlah</small>
                            <strong><?= (int) $reservation["quantity"]; ?> porsi</strong>
                        </div>
                        <div class="info-box">
                            <small>Total</small>
                            <strong>
                                <?= $reservation["total_price"] == 0 ? "Gratis" : "Rp " . number_format((float) $reservation["total_price"], 0, ",", "."); ?>
                            </strong>
                        </div>
                        <div class="info-box">
                            <small>Mulai Pickup</small>
                            <strong><?= date("d M Y, H:i", strtotime($reservation["pickup_start"])); ?></strong>
                        </div>
                        <div class="info-box">
                            <small>Batas Pickup</small>
                            <strong><?= date("d M Y, H:i", strtotime($reservation["pickup_end"])); ?></strong>
                        </div>
                    </div>

                    <div class="address"><?= icon("map-pin") ?> <?= e($reservation["restaurant_address"]); ?></div>

                    <?php if (!empty($reservation["note"])): ?>
                        <p class="fine">Catatan: <?= e($reservation["note"]); ?></p>
                    <?php endif; ?>

                    <?php if ($reservation["status"] === "reserved"): ?>
                        <div class="pickup-code">
                            <small>KODE PICKUP</small>
                            <strong><?= e($reservation["pickup_code"]); ?></strong>
                            <button
                                type="button"
                                class="btn btn-copy"
                                onclick="navigator.clipboard?.writeText('<?= e($reservation['pickup_code']); ?>'); this.textContent='Tersalin';"
                            >
                                Salin Kode
                            </button>
                            <div class="barcode-box">
                                <?= renderCode128Svg($reservation["pickup_code"]); ?>
                            </div>
                            <p class="qr-note">Tunjukkan kode atau barcode ini saat mengambil makanan di restoran.</p>
                        </div>

                        <div class="reservation-actions">
                            <form
                                method="POST"
                                onsubmit="return confirm('Yakin ingin membatalkan reservasi ini? Stok makanan akan dikembalikan.');"
                            >
                                <?= csrfField(); ?>
                                <input type="hidden" name="action" value="cancel_reservation">
                                <input type="hidden" name="reservation_id" value="<?= (int) $reservation["id"]; ?>">
                                <button type="submit" class="btn danger">Batalkan Reservasi</button>
                            </form>
                            <p class="fine">Pembatalan hanya dapat dilakukan selama reservasi masih aktif.</p>
                        </div>
                    <?php elseif ($reservation["status"] === "picked_up"): ?>
                        <div class="review-form">
                            <?php if (!empty($reservation["review_rating"])): ?>
                                <div class="review-item">
                                    <div class="review-head">
                                        <strong>Ulasan Kamu</strong>
                                        <span class="rating-badge"><?= stars((int) $reservation["review_rating"]); ?></span>
                                    </div>
                                    <?php if (!empty($reservation["review_comment"])): ?>
                                        <p class="notification-message"><?= e($reservation["review_comment"]); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <form method="POST">
                                    <?= csrfField(); ?>
                                    <input type="hidden" name="action" value="submit_review">
                                    <input type="hidden" name="reservation_id" value="<?= (int) $reservation["id"]; ?>">
                                    <label for="rating_<?= (int) $reservation["id"]; ?>">Beri Rating</label>
                                    <select id="rating_<?= (int) $reservation["id"]; ?>" name="rating" required>
                                        <option value="5">5 - Sangat Baik</option>
                                        <option value="4">4 - Baik</option>
                                        <option value="3">3 - Cukup</option>
                                        <option value="2">2 - Kurang</option>
                                        <option value="1">1 - Buruk</option>
                                    </select>
                                    <label for="comment_<?= (int) $reservation["id"]; ?>">Ulasan (opsional)</label>
                                    <input id="comment_<?= (int) $reservation["id"]; ?>" type="text" name="comment" maxlength="300" placeholder="Bagaimana kualitas makanannya?">
                                    <button type="submit" class="btn sm">Kirim Ulasan</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Navigasi halaman">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php
                    $q = ["page" => $i];
                    if ($statusFilter !== "") {
                        $q["status"] = $statusFilter;
                    }
                    ?>
                    <a href="reservations.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty">
            <h3>Belum ada reservasi</h3>
            <p>Yuk cari makanan surplus yang tersedia.</p>
            <a href="dashboard.php" class="btn">Cari Makanan</a>
        </div>
    <?php endif; ?>
</main>

<?php include "../partials/footer.php"; ?>
