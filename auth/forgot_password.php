<?php

require_once "../config/database.php";
require_once "../config/csrf.php";

$step = $_GET["step"] ?? "request";
$email = trim($_GET["email"] ?? ($_POST["email"] ?? ""));
$message = "";
$messageType = "";

function isLocalHost(): bool
{
    $host = strtolower(explode(":", $_SERVER["HTTP_HOST"] ?? "")[0]);
    return in_array($host, ["localhost", "127.0.0.1", "::1"], true);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();
    $action = $_POST["action"] ?? "";

    if ($action === "send_otp") {
        $email = trim($_POST["email"] ?? "");
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Format email tidak valid.";
            $messageType = "error";
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id, status FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && $user["status"] === "active") {
                    $otp = str_pad((string) random_int(0, 999999), 6, "0", STR_PAD_LEFT);
                    $expiresAt = date("Y-m-d H:i:s", time() + 900); // 15 menit

                    $pdo->prepare("UPDATE email_otps SET is_used = 1 WHERE email = ? AND action = 'reset_password' AND is_used = 0")
                        ->execute([$email]);

                    $pdo->prepare(
                        "INSERT INTO email_otps (email, otp_code, action, expires_at) VALUES (?, ?, 'reset_password', ?)"
                    )->execute([$email, $otp, $expiresAt]);

                    $step = "verify";
                    $message = "Kode OTP reset password telah dibuat (berlaku 15 menit).";
                    if (isLocalHost()) {
                        $message .= " [Mode Lokal — Kode OTP: " . $otp . "]";
                    }
                    $messageType = "success";
                } else {
                    // Pesan generik agar tidak membocorkan apakah email terdaftar
                    $step = "verify";
                    $message = "Jika email terdaftar dan aktif, kode OTP telah dikirimkan.";
                    $messageType = "success";
                }
            } catch (PDOException $e) {
                error_log("SANTAP+ forgot_password send_otp error: " . $e->getMessage());
                $message = "Terjadi kesalahan sistem. Silakan coba lagi.";
                $messageType = "error";
            }
        }
    }

    if ($action === "reset_password") {
        $step            = "verify";
        $email           = trim($_POST["email"] ?? "");
        $otpCode         = trim($_POST["otp_code"] ?? "");
        $newPassword     = $_POST["new_password"] ?? "";
        $confirmPassword = $_POST["confirm_password"] ?? "";

        if ($email === "" || $otpCode === "" || $newPassword === "") {
            $message = "Semua kolom wajib diisi.";
            $messageType = "error";
        } elseif (strlen($newPassword) < 8) {
            $message = "Password baru minimal 8 karakter.";
            $messageType = "error";
        } elseif ($newPassword !== $confirmPassword) {
            $message = "Konfirmasi password tidak cocok.";
            $messageType = "error";
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "SELECT * FROM email_otps
                     WHERE email = ? AND otp_code = ? AND action = 'reset_password' AND is_used = 0 AND expires_at > NOW()
                     ORDER BY id DESC LIMIT 1 FOR UPDATE"
                );
                $stmt->execute([$email, $otpCode]);
                $otpRow = $stmt->fetch();

                if (!$otpRow) {
                    throw new Exception("Kode OTP tidak valid atau sudah kedaluwarsa.");
                }

                $uStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND status = 'active' LIMIT 1 FOR UPDATE");
                $uStmt->execute([$email]);
                $userRow = $uStmt->fetch();

                if (!$userRow) {
                    throw new Exception("Akun tidak ditemukan atau tidak aktif.");
                }

                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $userRow["id"]]);
                $pdo->prepare("UPDATE email_otps SET is_used = 1 WHERE id = ?")->execute([$otpRow["id"]]);
                $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, 'password_reset', 'User mereset password melalui OTP.')")
                    ->execute([$userRow["id"]]);

                $pdo->commit();

                $step = "done";
                $message = "Password berhasil direset. Silakan masuk dengan password baru kamu.";
                $messageType = "success";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log("SANTAP+ forgot_password reset error: " . $e->getMessage());
                $message = "Terjadi kesalahan sistem. Silakan coba lagi.";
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
}

$base = "../";
$pageTitle = "Lupa Password";
include "../partials/header.php";
?>

<main class="auth">
    <div class="card">
        <h1>Reset Password</h1>
        <p class="muted">Masukkan email akun kamu untuk membuat kode OTP reset password.</p>

        <?php if ($message !== ""): ?>
            <div class="alert <?= e($messageType); ?>"><?= e($message); ?></div>
        <?php endif; ?>

        <?php if ($step === "done"): ?>
            <a href="login.php" class="btn block">Masuk Sekarang</a>
        <?php elseif ($step === "verify"): ?>
            <form method="POST">
                <?= csrfField(); ?>
                <input type="hidden" name="action" value="reset_password">

                <label for="fp_email">Email</label>
                <input id="fp_email" type="email" name="email" value="<?= e($email); ?>" required>

                <label for="fp_otp">Kode OTP (6 digit)</label>
                <input id="fp_otp" type="text" name="otp_code" maxlength="10" class="code-input" placeholder="123456" required>

                <label for="fp_pw">Password Baru</label>
                <input id="fp_pw" type="password" name="new_password" minlength="8" placeholder="Minimal 8 karakter" required>

                <label for="fp_cnf">Konfirmasi Password Baru</label>
                <input id="fp_cnf" type="password" name="confirm_password" minlength="8" required>

                <button type="submit">Simpan Password Baru</button>
            </form>
            <p class="muted"><a href="forgot_password.php">Kirim ulang kode OTP</a></p>
        <?php else: ?>
            <form method="POST">
                <?= csrfField(); ?>
                <input type="hidden" name="action" value="send_otp">

                <label for="fp_email">Email</label>
                <input id="fp_email" type="email" name="email" value="<?= e($email); ?>" placeholder="nama@email.com" required>

                <button type="submit">Kirim Kode OTP</button>
            </form>
        <?php endif; ?>

        <p class="muted"><a href="login.php"><?= icon("arrow-left") ?> Kembali ke halaman Masuk</a></p>
    </div>
</main>

<?php include "../partials/footer.php"; ?>
