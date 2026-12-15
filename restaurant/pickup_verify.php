<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = (int) $_SESSION["user"]["id"];

$message = "";
$messageType = "";
$reservation = null;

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

try {
    $stmt = $pdo->prepare("SELECT * FROM restaurants WHERE user_id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $restaurant = $stmt->fetch();

    if (!$restaurant) {
        die("Data restoran tidak ditemukan.");
    }
    if ($restaurant["status"] !== "approved") {
        die("Restoran belum disetujui oleh admin.");
    }

    $restaurantId = (int) $restaurant["id"];

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        verifyCsrf();
        $pickupCode = strtoupper(trim($_POST["pickup_code"] ?? ""));

        if ($pickupCode === "") {
            $message = "Masukkan kode pickup terlebih dahulu.";
            $messageType = "error";
        } else {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT
                    reservations.*,
                    foods.name AS food_name,
                    foods.restaurant_id,
                    foods.pickup_start,
                    foods.pickup_end,
                    users.name AS customer_name
                 FROM reservations
                 INNER JOIN foods ON reservations.food_id = foods.id
                 INNER JOIN users ON reservations.user_id = users.id
                 WHERE reservations.pickup_code = ?
                 AND foods.restaurant_id = ?
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmt->execute([$pickupCode, $restaurantId]);
            $reservation = $stmt->fetch();

            if (!$reservation) {
                $pdo->rollBack();
                $message = "Kode pickup tidak ditemukan atau bukan milik restoran ini.";
                $messageType = "error";
            } elseif ($reservation["status"] !== "reserved") {
                $pdo->rollBack();
                $message = match ($reservation["status"]) {
                    "picked_up" => "Pickup ini sudah pernah digunakan.",
                    "cancelled" => "Reservasi ini sudah dibatalkan.",
                    "expired"   => "Reservasi ini sudah kedaluwarsa.",
                    default     => "Reservasi tidak dapat diverifikasi.",
                };
                $messageType = "error";
            } else {
                $pickupStart = strtotime($reservation["pickup_start"]);
                $pickupEnd   = strtotime($reservation["pickup_end"]);

                if (time() < $pickupStart) {
                    $pdo->rollBack();
                    $message = "Waktu pickup belum dimulai.";
                    $messageType = "error";
                } elseif (time() > $pickupEnd) {
                    $stmt = $pdo->prepare(
                        "UPDATE reservations SET status = 'expired' WHERE id = ? AND status = 'reserved'"
                    );
                    $stmt->execute([$reservation["id"]]);
                    $pdo->commit();
                    $reservation["status"] = "expired";
                    $message = "Waktu pickup reservasi ini sudah berakhir.";
                    $messageType = "error";
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE reservations
                         SET status = 'picked_up',
                             picked_up_at = NOW(),
                             payment_status = 'paid'
                         WHERE id = ? AND status = 'reserved'"
                    );
                    $stmt->execute([$reservation["id"]]);

                    $stmt = $pdo->prepare(
                        "INSERT INTO notifications (user_id, type, title, message, link)
                         VALUES (?, 'pickup_success', 'Pickup berhasil', ?, 'user/reservations.php')"
                    );
                    $stmt->execute([
                        $reservation["user_id"],
                        "Pesanan " . $reservation["food_name"] . " sudah berhasil diambil.",
                    ]);

                    $stmt = $pdo->prepare(
                        "INSERT INTO activity_logs (user_id, action, description)
                         VALUES (?, 'pickup_verified', ?)"
                    );
                    $stmt->execute([
                        $userId,
                        "Pickup " . $reservation["pickup_code"] . " berhasil diverifikasi oleh restoran " . $restaurant["name"] . ".",
                    ]);

                    $pdo->commit();

                    $reservation["status"] = "picked_up";
                    $message = "Pickup berhasil diverifikasi! Pesanan sudah ditandai sebagai sudah diambil.";
                    $messageType = "success";
                }
            }
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    die("Terjadi kesalahan database.");
}

$base = "../";
$pageTitle = "Verifikasi Pickup";
include "../partials/header.php";
?>

<main class="container w-sm">
    <section class="page-head page-head--center">
        <h1>Verifikasi Pickup</h1>
        <p>Masukkan kode pickup pelanggan untuk memverifikasi pengambilan makanan.</p>
    </section>

    <div class="card">
        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType); ?>"><?= e($message); ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <?= csrfField(); ?>

            <label for="pickup_code">Kode Pickup</label>
            <input
                type="text"
                id="pickup_code"
                class="code-input"
                name="pickup_code"
                placeholder="Contoh: SNT-ABC12345"
                autocomplete="off"
                required
            >

            <button type="submit" class="btn block">Verifikasi Pickup</button>
        </form>

        <div class="scanner-wrap">
            <button type="button" id="btn-scan" class="btn outline block"><?= icon("camera") ?> <span id="btn-scan-label">Pindai Barcode / QR Kamera</span></button>
            <p id="scan-status" class="fine" hidden></p>
            <video id="scan-video" class="scanner-video" playsinline hidden></video>
        </div>

        <script>
        (function () {
            const btn = document.getElementById("btn-scan");
            const btnLabel = document.getElementById("btn-scan-label");
            const video = document.getElementById("scan-video");
            const status = document.getElementById("scan-status");
            const input = document.getElementById("pickup_code");
            let stream = null;
            let scanning = false;

            function stopScan() {
                scanning = false;
                if (stream) {
                    stream.getTracks().forEach(t => t.stop());
                    stream = null;
                }
                video.hidden = true;
                btnLabel.textContent = "Pindai Barcode / QR Kamera";
            }

            btn.addEventListener("click", async () => {
                if (scanning) {
                    stopScan();
                    return;
                }
                if (!("BarcodeDetector" in window) || !navigator.mediaDevices?.getUserMedia) {
                    status.hidden = false;
                    status.textContent = "Browser ini belum mendukung pemindai kamera otomatis. Silakan ketik kode pickup secara manual.";
                    return;
                }
                try {
                    status.hidden = false;
                    status.textContent = "Mengarahkan kamera ke kode pickup...";
                    stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment" } });
                    video.srcObject = stream;
                    await video.play();
                    video.hidden = false;
                    scanning = true;
                    btnLabel.textContent = "Tutup Kamera";

                    const detector = new BarcodeDetector({ formats: ["qr_code", "code_128"] });
                    const tick = async () => {
                        if (!scanning) return;
                        try {
                            const codes = await detector.detect(video);
                            if (codes.length > 0 && codes[0].rawValue) {
                                input.value = codes[0].rawValue.trim().toUpperCase();
                                stopScan();
                                status.textContent = "Kode terbaca: " + input.value + ". Klik Verifikasi Pickup.";
                                return;
                            }
                        } catch (e) {}
                        requestAnimationFrame(tick);
                    };
                    requestAnimationFrame(tick);
                } catch (err) {
                    stopScan();
                    status.hidden = false;
                    status.textContent = "Tidak dapat mengakses kamera. Pastikan izin kamera diberikan.";
                }
            });
        })();
        </script>

        <?php if ($reservation): ?>
            <div class="result">
                <?php if ($reservation["status"] === "picked_up"): ?>
                    <div class="result-icon"><?= icon("check-circle") ?></div>
                <?php endif; ?>

                <h2>Detail Reservasi</h2>

                <div class="kv-row">
                    <span>Pelanggan</span>
                    <strong><?= e($reservation["customer_name"]); ?></strong>
                </div>
                <div class="kv-row">
                    <span>Makanan</span>
                    <strong><?= e($reservation["food_name"]); ?></strong>
                </div>
                <div class="kv-row">
                    <span>Jumlah</span>
                    <strong><?= (int) $reservation["quantity"]; ?> porsi</strong>
                </div>
                <div class="kv-row">
                    <span>Total</span>
                    <strong><?= $reservation["total_price"] == 0 ? "Gratis" : "Rp " . number_format((float) $reservation["total_price"], 0, ",", "."); ?></strong>
                </div>
                <div class="kv-row">
                    <span>Kode Pickup</span>
                    <strong><?= e($reservation["pickup_code"]); ?></strong>
                </div>
                <div class="kv-row">
                    <span>Status</span>
                    <strong><?= e(statusLabel($reservation["status"])); ?></strong>
                </div>
            </div>
        <?php endif; ?>

        <a href="dashboard.php" class="back"><?= icon("arrow-left") ?> Kembali ke Dashboard</a>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
