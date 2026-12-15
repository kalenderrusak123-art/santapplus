<?php

if (PHP_SAPI !== "cli") {
    http_response_code(403);
    die("Akses ditolak: skrip ini hanya dapat dijalankan melalui CLI.");
}

require_once __DIR__ . "/../config/database.php";

try {
    $pdo->beginTransaction();

    // 1. Kedaluwarsakan makanan yang melewati pickup_end
    $stmt = $pdo->prepare(
        "UPDATE foods
         SET status = 'expired'
         WHERE status IN ('active', 'closed')
         AND pickup_end <= NOW()"
    );
    $stmt->execute();
    $expiredFoods = $stmt->rowCount();

    // 2. Kedaluwarsakan reservasi yang melewati pickup_end
    $stmt = $pdo->prepare(
        "SELECT
            reservations.id,
            reservations.user_id,
            reservations.food_id,
            reservations.quantity,
            foods.name AS food_name
         FROM reservations
         INNER JOIN foods ON reservations.food_id = foods.id
         WHERE reservations.status = 'reserved'
         AND foods.pickup_end <= NOW()
         FOR UPDATE"
    );
    $stmt->execute();
    $reservations = $stmt->fetchAll();

    $expiredReservations = 0;

    foreach ($reservations as $reservation) {
        $stmtUpdate = $pdo->prepare(
            "UPDATE reservations
             SET status = 'expired'
             WHERE id = ?
             AND status = 'reserved'"
        );
        $stmtUpdate->execute([$reservation["id"]]);

        if ($stmtUpdate->rowCount() > 0) {
            $expiredReservations++;

            $stmtNotification = $pdo->prepare(
                "INSERT INTO notifications (user_id, type, title, message, link)
                 VALUES (?, 'reservation_expired', ?, ?, ?)"
            );
            $stmtNotification->execute([
                $reservation["user_id"],
                "Reservasi Kedaluwarsa",
                "Reservasi makanan " . $reservation["food_name"] . " telah kedaluwarsa karena waktu pickup sudah berakhir.",
                "reservations.php",
            ]);

            $stmtLog = $pdo->prepare(
                "INSERT INTO activity_logs (user_id, action, description)
                 VALUES (?, 'reservation_expired', ?)"
            );
            $stmtLog->execute([
                $reservation["user_id"],
                "Reservasi #" . $reservation["id"] . " untuk makanan " . $reservation["food_name"] . " telah kedaluwarsa.",
            ]);
        }
    }

    $pdo->commit();

    echo "Expiry process berhasil dijalankan." . PHP_EOL;
    echo "Makanan expired: " . $expiredFoods . PHP_EOL;
    echo "Reservasi expired: " . $expiredReservations . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Gagal menjalankan expiry: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
