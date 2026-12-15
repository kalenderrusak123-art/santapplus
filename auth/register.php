<?php

require_once "../config/database.php";
require_once "../config/csrf.php";

$message = "";
$messageType = "";
$name = "";
$email = "";
$role = "user";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $name     = trim($_POST["name"] ?? "");
    $email    = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";
    $role     = $_POST["role"] ?? "user";

    if ($name === "" || $email === "" || $password === "") {
        $message = "Semua data wajib diisi.";
        $messageType = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Format email tidak valid.";
        $messageType = "error";
    } elseif (strlen($password) < 8) {
        $message = "Password minimal 8 karakter.";
        $messageType = "error";
    } elseif (!in_array($role, ["user", "restaurant"], true)) {
        $message = "Role tidak valid.";
        $messageType = "error";
    } else {
        try {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $check->execute([$email]);

            if ($check->fetch()) {
                $message = "Email sudah terdaftar.";
                $messageType = "error";
            } else {
                $pdo->beginTransaction();

                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $stmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)"
                );
                $stmt->execute([$name, $email, $hashedPassword, $role]);
                $userId = (int) $pdo->lastInsertId();

                if ($role === "restaurant") {
                    $restaurant = $pdo->prepare(
                        "INSERT INTO restaurants (user_id, name, address, status) VALUES (?, ?, ?, 'pending')"
                    );
                    $restaurant->execute([$userId, $name, "Belum diisi"]);
                }

                $log = $pdo->prepare(
                    "INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'user_registered', ?)"
                );
                $log->execute([
                    $userId,
                    "Pendaftaran akun baru (" . $role . "): " . $email,
                ]);

                $pdo->commit();

                if ($role === "restaurant") {
                    $message = "Pendaftaran restoran berhasil. Silakan masuk untuk melengkapi profil restoran sambil menunggu persetujuan admin.";
                } else {
                    $message = "Pendaftaran berhasil. Silakan login.";
                }
                $messageType = "success";
                $name = "";
                $email = "";
                $role = "user";
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = "Terjadi kesalahan pada database.";
            $messageType = "error";
        }
    }
}

$base = "../";
$pageTitle = "Daftar";
include "../partials/header.php";
?>

<main class="auth">
    <div class="card">
        <h1>Buat akun</h1>
        <p class="muted">Daftar untuk mulai menyelamatkan makanan.</p>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType) ?>"><?= e($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <?= csrfField() ?>

            <label for="name">Nama</label>
            <input id="name" type="text" name="name" value="<?= e($name) ?>" required>

            <label for="email">Email</label>
            <input id="email" type="email" name="email" value="<?= e($email) ?>" placeholder="nama@email.com" required>

            <label for="password">Password</label>
            <input id="password" type="password" name="password" placeholder="Minimal 8 karakter" minlength="8" required>

            <label for="role">Daftar sebagai</label>
            <select id="role" name="role" required>
                <option value="user" <?= $role === "user" ? "selected" : "" ?>>Pengguna</option>
                <option value="restaurant" <?= $role === "restaurant" ? "selected" : "" ?>>Restoran</option>
            </select>

            <button type="submit">Daftar</button>
        </form>

        <p class="muted">Sudah punya akun? <a href="login.php">Masuk</a></p>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
