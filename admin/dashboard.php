<?php

require_once "../config/database.php";
require_once "../config/auth.php";

roleRequired("admin");

try {

    /*
     * =========================
     * STATISTIK USER
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM users
         WHERE role = 'user'"
    );

    $totalUsers = $stmt->fetch()["total"];


    /*
     * =========================
     * STATISTIK RESTORAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM restaurants"
    );

    $totalRestaurants = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM restaurants
         WHERE status = 'pending'"
    );

    $pendingRestaurants = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM restaurants
         WHERE status = 'approved'"
    );

    $approvedRestaurants = $stmt->fetch()["total"];


    /*
     * =========================
     * STATISTIK MAKANAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM foods"
    );

    $totalFoods = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM foods
         WHERE status = 'active'"
    );

    $activeFoods = $stmt->fetch()["total"];


    /*
     * =========================
     * STATISTIK RESERVASI
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM reservations"
    );

    $totalReservations = $stmt->fetch()["total"];


    $stmt = $pdo->query(
        "SELECT COUNT(*) AS total
         FROM reservations
         WHERE status = 'picked_up'"
    );

    $pickedUpReservations = $stmt->fetch()["total"];


    /*
     * =========================
     * MAKANAN TERSELAMATKAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COALESCE(
            SUM(quantity),
            0
         ) AS total
         FROM reservations
         WHERE status = 'picked_up'"
    );

    $rescuedPortions = $stmt->fetch()["total"];


    /*
     * =========================
     * TOTAL PENDAPATAN
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT COALESCE(
            SUM(total_price),
            0
         ) AS total
         FROM reservations
         WHERE status = 'picked_up'"
    );

    $totalRevenue = $stmt->fetch()["total"];


    /*
     * =========================
     * PENDING RESTAURANT
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT
            restaurants.id,
            restaurants.name,
            restaurants.address,
            restaurants.phone,
            restaurants.created_at,
            users.email
         FROM restaurants
         INNER JOIN users
            ON restaurants.user_id = users.id
         WHERE restaurants.status = 'pending'
         ORDER BY restaurants.created_at DESC
         LIMIT 10"
    );

    $pendingList = $stmt->fetchAll();


    /*
     * =========================
     * AKTIVITAS TERBARU
     * =========================
     */

    $stmt = $pdo->query(
        "SELECT
            activity_logs.*,
            users.name AS user_name
         FROM activity_logs
         LEFT JOIN users
            ON activity_logs.user_id = users.id
         ORDER BY activity_logs.created_at DESC
         LIMIT 8"
    );

    $latestActivities = $stmt->fetchAll();


} catch (PDOException $e) {

    die("Terjadi kesalahan database.");

}

?>

<?php
$base = "../";
$pageTitle = "Dashboard Admin";
include "../partials/header.php";
?>



<main class="container">


    <div class="page-head">
    <h1>Dashboard Admin</h1>
    <p>Pantau aktivitas dan kelola seluruh sistem SANTAP+.</p>
</div>



    <!-- MENU ADMIN -->

    <section class="block">
    <h2>
            Menu Administrasi
        </h2>


        <div class="quick-links">

            <a
                class="quick-link"
                href="restaurant_approval.php"
            >
                Persetujuan
            </a>

            <a
                class="quick-link"
                href="users.php"
            >
                Users
            </a>


            <a
                class="quick-link"
                href="restaurants.php"
            >
                Restoran
            </a>


            <a
                class="quick-link"
                href="foods.php"
            >
                Makanan
            </a>

            <a
                class="quick-link"
                href="categories.php"
            >
                Kategori
            </a>


            <a
                class="quick-link"
                href="reservations.php"
            >
                Reservasi
            </a>


            <a
                class="quick-link"
                href="statistics.php"
            >
                Statistik
            </a>


            <a
                class="quick-link"
                href="activity_logs.php"
            >
                Log Aktivitas
            </a>

        </div>

    </section>



    <!-- STATISTIK -->

    <section class="stats cols-5">


        <div class="stat-card">
            <div class="stat-label">Total User</div>
            <div class="stat-value"><?= e($totalUsers); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Total Restoran</div>
            <div class="stat-value"><?= e($totalRestaurants); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Restoran Pending</div>
            <div class="stat-value"><?= e($pendingRestaurants); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Restoran Disetujui</div>
            <div class="stat-value"><?= e($approvedRestaurants); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Total Makanan</div>
            <div class="stat-value"><?= e($totalFoods); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Makanan Aktif</div>
            <div class="stat-value"><?= e($activeFoods); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Total Reservasi</div>
            <div class="stat-value"><?= e($totalReservations); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Pickup Berhasil</div>
            <div class="stat-value"><?= e($pickedUpReservations); ?></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Makanan Terselamatkan</div>
            <div class="stat-value"><?= e($rescuedPortions); ?> <small>porsi</small></div>
        </div>


        <div class="stat-card">
            <div class="stat-label">Total Pendapatan</div>
            <div class="stat-value">Rp <?= number_format(
                    $totalRevenue,
                    0,
                    ",",
                    "."
                ); ?></div>
        </div>


    </section>



    <!-- PENDING RESTAURANT -->

    <section class="block">

        <h2>
            Restoran Menunggu Approval
        </h2>


        <?php if (count($pendingList) > 0): ?>
<div class="table-wrap">
<table>

                    <thead>

                        <tr>

                            <th>
                                Restoran
                            </th>

                            <th>
                                Email
                            </th>

                            <th>
                                Alamat
                            </th>

                            <th>
                                Tanggal Daftar
                            </th>

                            <th>
                                Aksi
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach (
                            $pendingList
                            as $restaurant
                        ): ?>

                            <tr>

                                <td>
                                    <?= e(
                                        $restaurant["name"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $restaurant["email"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $restaurant["address"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $restaurant["created_at"]
                                    ); ?>
                                </td>


                                <td>

                                    <a
                                        class="btn sm"
                                        href="restaurant_approval.php?id=<?= e(
                                            $restaurant["id"]
                                        ); ?>"
                                    >
                                        Kelola
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>
</div>
<?php else: ?>
<div class="empty">

                    Tidak ada restoran
                    yang menunggu approval.

                </div>
<?php endif; ?>

    </section>



    <!-- AKTIVITAS TERBARU -->

    <section class="block">

        <h2>
            Aktivitas Terbaru
        </h2>


        <?php if (
                count($latestActivities) > 0
            ): ?>
<div class="table-wrap">
<table>

                    <thead>

                        <tr>

                            <th>
                                Waktu
                            </th>

                            <th>
                                User
                            </th>

                            <th>Aksi</th>

                            <th>
                                Deskripsi
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach (
                            $latestActivities
                            as $activity
                        ): ?>

                            <tr>

                                <td>
                                    <?= e(
                                        $activity["created_at"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $activity["user_name"]
                                        ?? "System"
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $activity["action"]
                                    ); ?>
                                </td>


                                <td>
                                    <?= e(
                                        $activity["description"]
                                    ); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>
</div>
<?php else: ?>
<div class="empty">

                    Belum ada aktivitas.

                </div>
<?php endif; ?>

    </section>


</main>


<?php include "../partials/footer.php"; ?>
