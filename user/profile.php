<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("user");

$userId = (int) $_SESSION["user"]["id"];
$success = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

$stmt = $pdo->prepare("SELECT id, name, email, role, status, created_at FROM users WHERE id = ? LIMIT 1");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    die("Data akun tidak ditemukan.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();
    $action = $_POST["action"] ?? "";

    if ($action === "update_profile") {
        $name = trim($_POST["name"] ?? "");
        if ($name === "" || strlen($name) > 100) {
            header("Location: profile.php?error=" . urlencode("Nama wajib diisi (maks 100 karakter)."));
            exit;
        }

        try {
            $pdo->prepare("UPDATE users SET name = ? WHERE id = ?")->execute([$name, $userId]);
            $_SESSION["user"]["name"] = $name;
            $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'profile_updated', ?)")
                ->execute([$userId, "User memperbarui nama profil menjadi " . $name]);
            header("Location: profile.php?success=" . urlencode("Profil berhasil diperbarui."));
            exit;
        } catch (PDOException $e) {
            header("Location: profile.php?error=" . urlencode("Gagal memperbarui profil."));
            exit;
        }
    }

    if ($action === "change_password") {
        $currentPassword = $_POST["current_password"] ?? "";
        $newPassword     = $_POST["new_password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if ($currentPassword === "" || $newPassword === "" || $confirmPassword === "") {
            header("Location: profile.php?error=" . urlencode("Semua kolom password wajib diisi."));
            exit;
        }
        if (strlen($newPassword) < 8) {
            header("Location: profile.php?error=" . urlencode("Password baru minimal 8 karakter."));
            exit;
        }
        if ($newPassword !== $confirmPassword) {
            header("Location: profile.php?error=" . urlencode("Konfirmasi password tidak cocok."));
            exit;
        }

        try {
            $pwStmt = $pdo->prepare("SELECT password FROM users WHERE id = ? LIMIT 1");
            $pwStmt->execute([$userId]);
            $hash = $pwStmt->fetchColumn();

            if (!$hash || !password_verify($currentPassword, $hash)) {
                header("Location: profile.php?error=" . urlencode("Password saat ini salah."));
                exit;
            }

            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$newHash, $userId]);
            $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'password_changed', 'User mengubah password akun.')")
                ->execute([$userId]);

            header("Location: profile.php?success=" . urlencode("Password berhasil diubah."));
            exit;
        } catch (PDOException $e) {
            header("Location: profile.php?error=" . urlencode("Gagal mengubah password."));
            exit;
        }
    }
}

$base = "../";
$pageTitle = "Profil Saya";
include "../partials/header.php";
?>

<main class="container w-md">
    <a href="dashboard.php" class="back"><?= icon("arrow-left") ?> Kembali ke Dashboard</a>

    <div class="page-head">
        <h1>Profil Saya</h1>
        <p>Kelola informasi akun dan keamanan password kamu.</p>
    </div>

    <?php if ($success !== ""): ?>
        <div class="alert success"><?= e($success); ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <div class="card block">
        <h2>Informasi Akun</h2>
        <form method="POST">
            <?= csrfField(); ?>
            <input type="hidden" name="action" value="update_profile">

            <label for="u_name">Nama Lengkap</label>
            <input id="u_name" type="text" name="name" maxlength="100" value="<?= e($user["name"]); ?>" required>

            <label for="u_email">Email</label>
            <input id="u_email" type="email" value="<?= e($user["email"]); ?>" disabled>

            <button type="submit" class="btn">Simpan Profil</button>
        </form>
    </div>

    <div class="card">
        <h2>Ubah Password</h2>
        <form method="POST">
            <?= csrfField(); ?>
            <input type="hidden" name="action" value="change_password">

            <label for="cur_pw">Password Saat Ini</label>
            <input id="cur_pw" type="password" name="current_password" required>

            <div class="form-row">
                <div>
                    <label for="new_pw">Password Baru</label>
                    <input id="new_pw" type="password" name="new_password" minlength="8" placeholder="Minimal 8 karakter" required>
                </div>
                <div>
                    <label for="cnf_pw">Konfirmasi Password Baru</label>
                    <input id="cnf_pw" type="password" name="confirm_password" minlength="8" required>
                </div>
            </div>

            <button type="submit" class="btn">Ubah Password</button>
        </form>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
