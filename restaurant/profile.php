<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("restaurant");

$userId = (int) $_SESSION["user"]["id"];

$stmt = $pdo->prepare("SELECT * FROM restaurants WHERE user_id = ? LIMIT 1");
$stmt->execute([$userId]);
$restaurant = $stmt->fetch();

if (!$restaurant) {
    die("Data restoran tidak ditemukan.");
}

$success = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $name        = trim($_POST["name"] ?? "");
    $ownerName   = trim($_POST["owner_name"] ?? "");
    $description = trim($_POST["description"] ?? "");
    $address     = trim($_POST["address"] ?? "");
    $city        = trim($_POST["city"] ?? "");
    $phone       = trim($_POST["phone"] ?? "");
    $openHours   = trim($_POST["open_hours"] ?? "");
    $latitude    = trim($_POST["latitude"] ?? "");
    $longitude   = trim($_POST["longitude"] ?? "");

    if ($name === "") {
        header("Location: profile.php?error=" . urlencode("Nama restoran wajib diisi."));
        exit;
    }
    if ($address === "") {
        header("Location: profile.php?error=" . urlencode("Alamat restoran wajib diisi."));
        exit;
    }
    if (strlen($name) > 150) {
        header("Location: profile.php?error=" . urlencode("Nama restoran terlalu panjang."));
        exit;
    }
    if ($phone !== "" && strlen($phone) > 30) {
        header("Location: profile.php?error=" . urlencode("Nomor telepon terlalu panjang."));
        exit;
    }

    $latitudeValue  = null;
    $longitudeValue = null;

    if ($latitude !== "") {
        if (!is_numeric($latitude) || $latitude < -90 || $latitude > 90) {
            header("Location: profile.php?error=" . urlencode("Latitude tidak valid."));
            exit;
        }
        $latitudeValue = $latitude;
    }

    if ($longitude !== "") {
        if (!is_numeric($longitude) || $longitude < -180 || $longitude > 180) {
            header("Location: profile.php?error=" . urlencode("Longitude tidak valid."));
            exit;
        }
        $longitudeValue = $longitude;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "UPDATE restaurants
             SET name = ?, owner_name = ?, description = ?, address = ?, city = ?,
                 phone = ?, open_hours = ?, latitude = ?, longitude = ?
             WHERE id = ? AND user_id = ?"
        );
        $stmt->execute([
            $name,
            $ownerName !== "" ? $ownerName : null,
            $description !== "" ? $description : null,
            $address,
            $city !== "" ? $city : null,
            $phone !== "" ? $phone : null,
            $openHours !== "" ? $openHours : null,
            $latitudeValue,
            $longitudeValue,
            $restaurant["id"],
            $userId,
        ]);

        $stmt = $pdo->prepare(
            "INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'restaurant_profile_updated', ?)"
        );
        $stmt->execute([$userId, "Profil restoran " . $name . " diperbarui."]);

        $pdo->commit();

        header("Location: profile.php?success=updated");
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header("Location: profile.php?error=" . urlencode("Profil gagal diperbarui."));
        exit;
    }
}

$stmt = $pdo->prepare("SELECT * FROM restaurants WHERE id = ? AND user_id = ? LIMIT 1");
$stmt->execute([$restaurant["id"], $userId]);
$restaurant = $stmt->fetch();

$base = "../";
$pageTitle = "Profil Restoran";
include "../partials/header.php";
?>

<main class="container w-md">
    <a href="dashboard.php" class="back"><?= icon("arrow-left") ?> Kembali ke Dashboard</a>

    <div class="page-head">
        <h1>Profil Restoran</h1>
        <p>Kelola informasi restoran yang ditampilkan kepada pengguna SANTAP+.</p>
    </div>

    <?php if ($restaurant["status"] === "pending"): ?>
        <div class="alert warning">Status restoran: <strong>Menunggu Persetujuan Admin</strong>. Lengkapi data di bawah agar segera ditinjau.</div>
    <?php elseif ($restaurant["status"] === "rejected"): ?>
        <div class="alert error">Status restoran: <strong>Ditolak</strong>.</div>
    <?php endif; ?>

    <?php if ($success === "updated"): ?>
        <div class="alert success">Profil restoran berhasil diperbarui.</div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <div class="card">
        <form method="POST" action="">
            <?= csrfField(); ?>

            <div class="form-row">
                <div>
                    <label for="r_name">Nama Restoran</label>
                    <input id="r_name" type="text" name="name" maxlength="150" required value="<?= e($restaurant["name"]); ?>">
                </div>
                <div>
                    <label for="r_owner">Nama Pemilik / PIC</label>
                    <input id="r_owner" type="text" name="owner_name" maxlength="100" value="<?= e($restaurant["owner_name"] ?? ""); ?>">
                </div>
            </div>

            <label for="r_desc">Deskripsi Restoran</label>
            <textarea id="r_desc" name="description" rows="4"><?= e($restaurant["description"] ?? ""); ?></textarea>

            <label for="r_address">Alamat Lengkap</label>
            <textarea id="r_address" name="address" rows="3" required><?= e($restaurant["address"]); ?></textarea>

            <div class="form-row">
                <div>
                    <label for="r_city">Kota</label>
                    <input id="r_city" type="text" name="city" maxlength="100" value="<?= e($restaurant["city"] ?? ""); ?>" placeholder="Contoh: Surabaya">
                </div>
                <div>
                    <label for="r_phone">Nomor Telepon</label>
                    <input id="r_phone" type="text" name="phone" maxlength="30" value="<?= e($restaurant["phone"] ?? ""); ?>">
                </div>
            </div>

            <label for="r_hours">Jam Operasional</label>
            <input id="r_hours" type="text" name="open_hours" maxlength="120" value="<?= e($restaurant["open_hours"] ?? ""); ?>" placeholder="Contoh: 09:00 - 21:00">

            <div class="form-row">
                <div>
                    <label for="r_lat">Latitude (opsional)</label>
                    <input id="r_lat" type="text" name="latitude" value="<?= e($restaurant["latitude"] ?? ""); ?>" placeholder="-7.250445">
                </div>
                <div>
                    <label for="r_lng">Longitude (opsional)</label>
                    <input id="r_lng" type="text" name="longitude" value="<?= e($restaurant["longitude"] ?? ""); ?>" placeholder="112.768845">
                </div>
            </div>

            <button type="submit" class="btn block">Simpan Perubahan</button>
        </form>

        <div class="divider-top">
            <h2>Informasi Akun</h2>
            <div class="kv-row">
                <span>Status</span>
                <strong>
                    <span class="status <?= e($restaurant["status"]); ?>">
                        <?= e(["pending" => "Menunggu", "approved" => "Disetujui", "rejected" => "Ditolak"][$restaurant["status"]] ?? $restaurant["status"]); ?>
                    </span>
                </strong>
            </div>
            <div class="kv-row">
                <span>Terdaftar sejak</span>
                <strong><?= date("d M Y H:i", strtotime($restaurant["created_at"])); ?></strong>
            </div>
        </div>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
