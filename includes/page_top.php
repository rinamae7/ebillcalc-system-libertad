<?php

function include_page_top($title, $subtitle, $role = 'admin') {
    $css  = '../assets/css/style.css';
    $bsCSS = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css';
    $bsICON= 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css';
    $badgeClass = $role === 'admin' ? 'admin' : '';
    $badgeLabel = $role === 'admin' ? 'Admin' : 'Customer';
    $full_name  = htmlspecialchars($_SESSION['full_name']);
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
<title>{$title} — E-BillCalc</title>
<link rel="stylesheet" href="{$bsCSS}">
<link rel="stylesheet" href="{$bsICON}">
<link rel="stylesheet" href="{$css}">
</head>
<body>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<div class="app-wrapper">
HTML;
    if ($role === 'admin') {
        include __DIR__ . '/admin_sidebar.php';
    } else {
        include __DIR__ . '/user_sidebar.php';
    }
    echo <<<HTML
<div class="main-content">
<div class="topbar">
  <div class="d-flex align-items-center gap-2">
    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle menu">
      <i class="bi bi-list"></i>
    </button>
    <div>
      <div class="topbar-title">{$title}</div>
      <div class="topbar-sub">{$subtitle}</div>
    </div>
  </div>
  <div class="topbar-right">
    <span class="role-badge {$badgeClass}">{$badgeLabel}</span>
    <span class="topbar-username">{$full_name}</span>
  </div>
</div>
<div class="page-body">
HTML;
}

function include_page_bottom() {
    echo <<<HTML
</div></div></div>
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="../assets/js/app.js?v=bill-view-1"></script>
</body></html>
HTML;
}

?>
