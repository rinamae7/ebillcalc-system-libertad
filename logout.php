<?php
require_once __DIR__ . '/includes/session.php';
$portal = ($_GET['portal'] ?? 'admin') === 'user' ? 'user' : 'admin';
startPortalSession($portal);
$_SESSION = [];
$params = session_get_cookie_params();
setcookie(session_name(), '', ['expires'=>time()-3600, 'path'=>$params['path'], 'httponly'=>true, 'secure'=>$params['secure'], 'samesite'=>'Lax']);
session_destroy();
header('Location: login.php?portal=' . $portal); exit();
