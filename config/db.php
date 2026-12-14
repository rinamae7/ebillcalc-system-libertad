<?php
// ── Database connection ─────────────────────────────────────────────
// PHP 8.1+ makes mysqli throw exceptions by default. This app checks
// return values (execute() === false, $conn->error), so keep the classic
// behaviour; otherwise a duplicate username / bad query becomes a blank
// HTTP 500 instead of a readable error message.
mysqli_report(MYSQLI_REPORT_OFF);

date_default_timezone_set('Asia/Manila');

$host     = "localhost";
$username = "root";
$password = "";
$database = "mebillcal";

$conn = @new mysqli($host, $username, $password, $database);

if ($conn->connect_error) {
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
        || strpos($_SERVER['REQUEST_URI'] ?? '', '/ajax/') !== false;
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
        exit();
    }
    die("Connection Failed: " . htmlspecialchars($conn->connect_error) .
        " — make sure MySQL is running and the database '{$database}' was imported from database.sql.");
}

$conn->set_charset("utf8mb4");
$conn->query("SET time_zone = '+08:00'");   // keep CURDATE() in sync with PHP (Asia/Manila)

// Keep bill statuses accurate on every request (no cron job needed):
// an unpaid bill whose due date has passed becomes 'overdue'.
$conn->query("UPDATE bills SET status = 'overdue' WHERE status = 'unpaid' AND due_date < CURDATE()");
