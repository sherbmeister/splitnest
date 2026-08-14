<?php
require_once __DIR__ . '/auth.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
$_SESSION = [];
if (ini_get('session.use_cookies')) {
  $p = session_get_cookie_params();
  setcookie(session_name(), '', [
    'expires' => time() - 42000,
    'path' => $p['path'] ?: '/',
    'domain' => $p['domain'] ?: '',
    'secure' => (bool)$p['secure'],
    'httponly' => (bool)$p['httponly'],
    'samesite' => $p['samesite'] ?? 'Lax',
  ]);
}
session_destroy();
header('Location: login.php'); exit;
