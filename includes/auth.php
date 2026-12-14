<?php

function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login.php?portal=" . (session_name() === "EBILLADMIN" ? "admin" : "user"));
        exit();
    }
}

function requireAdmin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login.php?portal=" . (session_name() === "EBILLADMIN" ? "admin" : "user"));
        exit();
    }
    if ($_SESSION['role'] !== 'admin') {
        header("Location: ../user/dashboard.php");
        exit();
    }
}

function requireUser() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../login.php?portal=" . (session_name() === "EBILLADMIN" ? "admin" : "user"));
        exit();
    }
    if ($_SESSION['role'] === 'admin') {
        header("Location: ../admin/dashboard.php");
        exit();
    }
}

function json_response($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

?>
