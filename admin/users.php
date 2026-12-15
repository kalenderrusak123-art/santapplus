<?php

require_once "../config/database.php";
require_once "../config/auth.php";
require_once "../config/csrf.php";

roleRequired("admin");

$search = trim($_GET["search"] ?? "");
$roleFilter = $_GET["role"] ?? "";
$statusFilter = $_GET["status"] ?? "";

$allowedRoles = ["user", "restaurant", "admin"];
$allowedStatuses = ["active", "inactive"];

if ($roleFilter !== "" && !in_array($roleFilter, $allowedRoles, true)) {
    $roleFilter = "";
}
if ($statusFilter !== "" && !in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verifyCsrf();

    $userId = (int) ($_POST["user_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($userId <= 0 || !in_array($action, ["activate", "deactivate"], true)) {
        header("Location: users.php?error=" . urlencode("Aksi tidak valid."));
        exit;
    }

    if ($userId === (int) $_SESSION["user"]["id"]) {
        header("Location: users.php?error=" . urlencode("Akun admin yang sedang digunakan tidak dapat diubah."));
        exit;
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$userId]);
        $targetUser = $stmt->fetch();

        if (!$targetUser) {
            throw new Exception("User tidak ditemukan.");
        }

        $newStatus = $action === "activate" ? "active" : "inactive";
        if ($targetUser["status"] === $newStatus) {
            throw new Exception("Status user sudah " . $newStatus . ".");
        }

        $pdo->prepare("UPDATE users SET status = ? WHERE id = ?")->execute([$newStatus, $userId]);

        $actionName = $action === "activate" ? "user_activated" : "user_deactivated";
        $description = "Admin mengubah status user " . $targetUser["name"] . " menjadi " . $newStatus . ".";
        $pdo->prepare("INSERT INTO activity_logs (user_id, action, description) VALUES (?, ?, ?)")
            ->execute([$_SESSION["user"]["id"], $actionName, $description]);

        $pdo->commit();
        header("Location: users.php?success=" . urlencode("Status user berhasil diperbarui."));
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        header("Location: users.php?error=" . urlencode($e->getMessage()));
        exit;
    }
}

$success = $_GET["success"] ?? "";
$error   = $_GET["error"] ?? "";

$userStats = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(role = 'user') AS total_users,
        SUM(role = 'restaurant') AS total_restaurants,
        SUM(role = 'admin') AS total_admins,
        SUM(status = 'active') AS total_active,
        SUM(status = 'inactive') AS total_inactive
     FROM users"
)->fetch();

$perPage = 10;
$page = max(1, (int) ($_GET["page"] ?? 1));

$where = [];
$params = [];

if ($search !== "") {
    $where[] = "(name LIKE ? OR email LIKE ?)";
    $kw = "%$search%";
    array_push($params, $kw, $kw);
}
if ($roleFilter !== "") {
    $where[] = "role = ?";
    $params[] = $roleFilter;
}
if ($statusFilter !== "") {
    $where[] = "status = ?";
    $params[] = $statusFilter;
}

$whereSql = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";

$stmt = $pdo->prepare("SELECT COUNT(*) FROM users $whereSql");
$stmt->execute($params);
$totalRows = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT id, name, email, role, status, created_at FROM users $whereSql ORDER BY id DESC LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

function roleLabel($role)
{
    return match ($role) {
        "user"       => "User",
        "restaurant" => "Restoran",
        "admin"      => "Admin",
        default      => ucfirst($role),
    };
}

$base = "../";
$pageTitle = "Manajemen User";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Manajemen User</h1>
        <p>Kelola seluruh akun yang terdaftar di SANTAP+.</p>
    </div>

    <?php if ($success !== ""): ?>
        <div class="alert success"><?= e($success); ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert error"><?= e($error); ?></div>
    <?php endif; ?>

    <section class="stats cols-5">
        <div class="stat-card">
            <div class="stat-label">Total Akun</div>
            <div class="stat-value"><?= (int) ($userStats["total"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Customer</div>
            <div class="stat-value"><?= (int) ($userStats["total_users"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Restoran</div>
            <div class="stat-value"><?= (int) ($userStats["total_restaurants"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Aktif</div>
            <div class="stat-value"><?= (int) ($userStats["total_active"] ?? 0); ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Nonaktif</div>
            <div class="stat-value"><?= (int) ($userStats["total_inactive"] ?? 0); ?></div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-head">
            <h2>Daftar User</h2>
        </div>

        <form method="GET" action="users.php" class="filter-bar">
            <input type="text" name="search" placeholder="Cari nama atau email..." value="<?= e($search); ?>">
            <select name="role">
                <option value="">Semua Role</option>
                <option value="user" <?= $roleFilter === "user" ? "selected" : ""; ?>>User</option>
                <option value="restaurant" <?= $roleFilter === "restaurant" ? "selected" : ""; ?>>Restoran</option>
                <option value="admin" <?= $roleFilter === "admin" ? "selected" : ""; ?>>Admin</option>
            </select>
            <select name="status">
                <option value="">Semua Status</option>
                <option value="active" <?= $statusFilter === "active" ? "selected" : ""; ?>>Aktif</option>
                <option value="inactive" <?= $statusFilter === "inactive" ? "selected" : ""; ?>>Nonaktif</option>
            </select>
            <button type="submit" class="btn">Cari</button>
            <?php if ($search !== "" || $roleFilter !== "" || $statusFilter !== ""): ?>
                <a href="users.php" class="btn outline">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (empty($users)): ?>
            <div class="empty"><p>Tidak ada user yang ditemukan.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Terdaftar</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <div class="cell-title"><?= e($user["name"]); ?></div>
                                    <div class="cell-sub">#<?= (int) $user["id"]; ?></div>
                                </td>
                                <td><?= e($user["email"]); ?></td>
                                <td><span class="tag"><?= e(roleLabel($user["role"])); ?></span></td>
                                <td>
                                    <span class="tag <?= $user["status"] === "active" ? "ok" : "danger"; ?>">
                                        <?= e(ucfirst($user["status"])); ?>
                                    </span>
                                </td>
                                <td><?= date("d M Y H:i", strtotime($user["created_at"])); ?></td>
                                <td>
                                    <?php if ((int) $user["id"] === (int) $_SESSION["user"]["id"]): ?>
                                        <span class="muted">Akun Saya</span>
                                    <?php elseif ($user["status"] === "active"): ?>
                                        <form method="POST" action="users.php" class="inline">
                                            <?= csrfField(); ?>
                                            <input type="hidden" name="user_id" value="<?= (int) $user["id"]; ?>">
                                            <input type="hidden" name="action" value="deactivate">
                                            <button type="submit" class="btn danger sm">Nonaktifkan</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="users.php" class="inline">
                                            <?= csrfField(); ?>
                                            <input type="hidden" name="user_id" value="<?= (int) $user["id"]; ?>">
                                            <input type="hidden" name="action" value="activate">
                                            <button type="submit" class="btn sm">Aktifkan</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination" aria-label="Navigasi halaman">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <?php
                        $q = ["page" => $i];
                        if ($search !== "") {
                            $q["search"] = $search;
                        }
                        if ($roleFilter !== "") {
                            $q["role"] = $roleFilter;
                        }
                        if ($statusFilter !== "") {
                            $q["status"] = $statusFilter;
                        }
                        ?>
                        <a href="users.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
