<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("admin");

$search = trim($_GET["search"] ?? "");
$action = trim($_GET["action"] ?? "");
$perPage = 20;
$page = max(1, (int) ($_GET["page"] ?? 1));

$where = "WHERE 1=1";
$params = [];

if ($search !== "") {
    $where .= " AND (al.action LIKE ? OR al.description LIKE ? OR u.name LIKE ? OR u.email LIKE ?)";
    $kw = "%$search%";
    array_push($params, $kw, $kw, $kw, $kw);
}
if ($action !== "") {
    $where .= " AND al.action = ?";
    $params[] = $action;
}

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs al LEFT JOIN users u ON u.id = al.user_id $where");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT al.id, al.user_id, al.action, al.description, al.created_at,
            u.name AS user_name, u.email AS user_email, u.role AS user_role
     FROM activity_logs al
     LEFT JOIN users u ON u.id = al.user_id
     $where
     ORDER BY al.created_at DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actions = $pdo->query(
    "SELECT DISTINCT action FROM activity_logs WHERE action IS NOT NULL AND action != '' ORDER BY action ASC"
)->fetchAll();

$logStats = $pdo->query("SELECT COUNT(*) AS total_logs FROM activity_logs")->fetch();

$base = "../";
$pageTitle = "Activity Logs";
include "../partials/header.php";
?>

<main class="container">
    <div class="page-head">
        <h1>Activity Logs</h1>
        <p>Riwayat seluruh aktivitas sistem SANTAP+ (Total: <?= (int) ($logStats["total_logs"] ?? 0); ?> log).</p>
    </div>

    <section class="panel">
        <div class="panel-head">
            <h2>Riwayat Aktivitas</h2>
        </div>

        <form method="GET" class="filter-bar">
            <input type="text" name="search" value="<?= e($search); ?>" placeholder="Nama / email / action / deskripsi...">
            <select name="action">
                <option value="">Semua aktivitas</option>
                <?php foreach ($actions as $item): ?>
                    <option value="<?= e($item["action"]); ?>" <?= $action === $item["action"] ? "selected" : ""; ?>>
                        <?= e($item["action"]); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn">Terapkan</button>
            <?php if ($search !== "" || $action !== ""): ?>
                <a href="activity_logs.php" class="btn outline">Reset</a>
            <?php endif; ?>
        </form>

        <?php if (!$logs): ?>
            <div class="empty"><p>Belum ada aktivitas yang ditemukan.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Action</th>
                            <th>Deskripsi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?= date("d M Y H:i", strtotime($log["created_at"])); ?></td>
                                <td>
                                    <?php if ($log["user_name"]): ?>
                                        <div class="cell-title"><?= e($log["user_name"]); ?></div>
                                        <div class="cell-sub"><?= e($log["user_email"]); ?></div>
                                    <?php else: ?>
                                        <span class="muted">System</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="tag"><?= e(strtoupper($log["user_role"] ?? "SYSTEM")); ?></span></td>
                                <td><strong><?= e($log["action"]); ?></strong></td>
                                <td><?= e($log["description"]); ?></td>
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
                        if ($action !== "") {
                            $q["action"] = $action;
                        }
                        ?>
                        <a href="activity_logs.php?<?= e(http_build_query($q)); ?>" class="<?= $i === $page ? "active" : ""; ?>"><?= $i; ?></a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>

<?php include "../partials/footer.php"; ?>
