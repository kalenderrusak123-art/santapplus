<?php

require_once "../config/database.php";
require_once "../config/csrf.php";

$message = "";
$messageType = "";

$maxAttempts = 5;
$lockoutSeconds = 300; // 5 menit

if (!isset($_SESSION["login_attempts"])) {
    $_SESSION["login_attempts"] = ["count" => 0, "locked_until" => 0];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $now = time();
    if ($now < (int) ($_SESSION["login_attempts"]["locked_until"] ?? 0)) {
        $wait = (int) $_SESSION["login_attempts"]["locked_until"] - $now;
        $message = "Terlalu banyak percobaan login gagal. Coba lagi dalam " . ceil($wait / 60) . " menit.";
        $messageType = "error";
    } else {
        $email    = trim($_POST["email"] ?? "");
        $password = $_POST["password"] ?? "";

        if ($email === "" || $password === "") {
            $message = "Email dan password wajib diisi.";
            $messageType = "error";
        } else {
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, $user["password"])) {
                    $_SESSION["login_attempts"]["count"] = (int) ($_SESSION["login_attempts"]["count"] ?? 0) + 1;
                    if ($_SESSION["login_attempts"]["count"] >= $maxAttempts) {
                        $_SESSION["login_attempts"]["locked_until"] = $now + $lockoutSeconds;
                        $_SESSION["login_attempts"]["count"] = 0;
                        $message = "Terlalu banyak percobaan login gagal. Akun dikunci sementara selama 5 menit.";
                    } else {
                        $remaining = $maxAttempts - $_SESSION["login_attempts"]["count"];
                        $message = "Email atau password salah. Sisa percobaan: " . $remaining . ".";
                    }
                    $messageType = "error";
                } elseif ($user["status"] !== "active") {
                    $message = "Akun kamu sedang tidak aktif.";
                    $messageType = "error";
                } else {
                    $_SESSION["login_attempts"] = ["count" => 0, "locked_until" => 0];
                    session_regenerate_id(true);

                    $_SESSION["user"] = [
                        "id"    => $user["id"],
                        "name"  => $user["name"],
                        "email" => $user["email"],
                        "role"  => $user["role"],
                    ];

                    if ($user["role"] === "user") {
                        header("Location: ../user/dashboard.php");
                        exit;
                    } elseif ($user["role"] === "restaurant") {
                        header("Location: ../restaurant/dashboard.php");
                        exit;
                    } elseif ($user["role"] === "admin") {
                        header("Location: ../admin/dashboard.php");
                        exit;
                    } else {
                        $message = "Role akun tidak dikenali.";
                        $messageType = "error";
                    }
                }
            } catch (PDOException $e) {
                error_log("SANTAP+ login error: " . $e->getMessage());
                $message = "Terjadi kesalahan pada database.";
                $messageType = "error";
            }
        }
    }
}

$base = "../";
$pageTitle = "Masuk";
include "../partials/header.php";
?>

<main class="auth">
    <div class="card">
        <h1>Masuk</h1>
        <p class="muted">Masuk untuk melanjutkan ke akun kamu.</p>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType) ?>"><?= e($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <?= csrfField() ?>

            <label for="email">Email</label>
            <input id="email" type="email" name="email" placeholder="nama@email.com" required>

            <label for="password">Password</label>
            <input id="password" type="password" name="password" required>

            <button type="submit">Masuk</button>
        </form>

        <p class="muted">
            <a href="forgot_password.php">Lupa password?</a> · Belum punya akun? <a href="register.php">Daftar</a>
        </p>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
