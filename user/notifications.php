<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("user");

$user = currentUser();

$message = "";
$error = "";

$perPage = 15;
$page    = max(1, (int) ($_GET["page"] ?? 1));

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();
    $action = $_POST["action"] ?? "";

    if ($action === "mark_all_read") {
        try {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$user["id"]]);
            $message = "Semua notifikasi telah ditandai sudah dibaca.";
        } catch (PDOException $e) {
            $error = "Gagal memperbarui notifikasi.";
        }
    }
}

$notifications = [];
$totalRows = 0;
$totalPages = 1;

try {
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ?");
    $countStmt->execute([$user["id"]]);
    $totalRows = (int) $countStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute([$user["id"]]);
    $notifications = $stmt->fetchAll();
} catch (PDOException $e) {
    $notifications = [];
    $error = "Gagal mengambil notifikasi.";
}

if ($_SERVER["REQUEST_METHOD"] === "GET" && count($notifications) > 0) {
    try {
        $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$user["id"]]);
    } catch (PDOException $e) {
        $error = "Gagal memperbarui status notifikasi.";
    }
}

function notificationIcon($type)
{
    return match ($type) {
        "reservation", "reservation_success" => "check-circle",
        "reservation_cancelled"              => "x-circle",
        "reservation_expired"                => "clock",
        "pickup", "pickup_success"           => "shopping-bag",
        "restaurant_approved"                => "store",
        "restaurant_rejected"                => "alert-triangle",
        default                              => "bell",
    };
}

function resolveNotificationLink($link)
{
    $link = trim((string) $link);
    if ($link === "" || str_starts_with($link, "http")) {
        return "";
    }
    if (str_starts_with($link, "../")) {
        return $link;
    }
    if (str_starts_with($link, "user/")) {
        return substr($link, 5);
    }
    return $link;
}

$base = "../";
$pageTitle = "Notifikasi";
include "../partials/header.php";
?>

<main class="container w-md">
    <div class="page-head page-head--split">
        <div>
            <div class="eyebrow">PUSAT INFORMASI</div>
            <h1>Notifikasi</h1>
            <p>Semua informasi tentang reservasi dan aktivitas SANTAP+ kamu.</p>
        </div>

        <?php if (count($notifications) > 0): ?>
            <form method="POST">
                <?= csrfField(); ?>
                <input type="hidden" name="action" value="mark_all_read">
                <button type="submit" class="btn">
                    <?= icon("check-all") ?>
                    Tandai semua dibaca
                </button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($message): ?>
        <div class="alert success"><?= e($message); ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <?php if (count($notifications) > 0): ?>
        <div class="notification-list">
            <?php foreach ($notifications as $notification): ?>
                <?php $resolvedLink = resolveNotificationLink($notification["link"] ?? ""); ?>
                <div class="notification-card <?= (int) $notification["is_read"] === 0 ? "unread" : ""; ?>">
                    <div class="notification-icon">
                        <?= icon(notificationIcon($notification["type"])); ?>
                    </div>

                    <div class="notification-content">
                        <h3 class="notification-title"><?= e($notification["title"]); ?></h3>
                        <p class="notification-message"><?= e($notification["message"]); ?></p>
                        <div class="notification-date">
                            <?= icon("clock") ?>
                            <?= date("d M Y, H:i", strtotime($notification["created_at"])); ?>
                        </div>
                        <?php if ($resolvedLink !== ""): ?>
                            <a href="<?= e($resolvedLink); ?>" class="notification-link">Lihat detail <?= icon("arrow-right") ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Navigasi halaman">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="notifications.php?page=<?= $i; ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty">
            <div class="empty-icon"><?= icon("bell-off") ?></div>
            <h3>Belum ada notifikasi</h3>
            <p>Notifikasi aktivitas SANTAP+ kamu akan muncul di sini.</p>
        </div>
    <?php endif; ?>
</main>

<?php include "../partials/footer.php"; ?>
