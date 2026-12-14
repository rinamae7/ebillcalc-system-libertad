<?php
function startPortalSession(string $portal): void {
    if (!in_array($portal, ['admin', 'user'], true)) { http_response_code(400); exit('Invalid portal'); }
    session_name($portal === 'admin' ? 'EBILLADMIN' : 'EBILLUSER');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $base = preg_replace('~/(admin|user|ajax)/[^/]+$~', '', $_SERVER['SCRIPT_NAME'] ?? '');
    if (!preg_match('~/(admin|user|ajax)/[^/]+$~', $_SERVER['SCRIPT_NAME'] ?? '')) $base = dirname($_SERVER['SCRIPT_NAME'] ?? '/');
    session_set_cookie_params(['lifetime'=>0, 'path'=>rtrim($base, '/'). '/', 'httponly'=>true, 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite'=>'Lax']);
    session_start();
    if (isset($_SESSION['role']) && $_SESSION['role'] !== $portal) { $_SESSION = []; }
}
