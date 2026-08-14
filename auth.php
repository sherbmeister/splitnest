<?php
require_once __DIR__ . '/config.php';
if (session_status() === PHP_SESSION_NONE) {
  if (defined('SESSION_COOKIE_NAME') && SESSION_COOKIE_NAME) {
    session_name(SESSION_COOKIE_NAME);
  }
  $lifetime = defined('SESSION_LIFETIME_SECONDS') ? (int)SESSION_LIFETIME_SECONDS : 0;
  if ($lifetime > 0) {
    ini_set('session.gc_maxlifetime', (string)$lifetime);
    session_set_cookie_params([
      'lifetime' => $lifetime,
      'path' => '/',
      'domain' => '',
      'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
      'httponly' => true,
      'samesite' => 'Lax',
    ]);
  }
  session_start();
  if ($lifetime > 0 && session_id() !== '') {
    $p = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
      'expires' => time() + $lifetime,
      'path' => $p['path'] ?: '/',
      'domain' => $p['domain'] ?: '',
      'secure' => (bool)$p['secure'],
      'httponly' => (bool)$p['httponly'],
      'samesite' => $p['samesite'] ?? 'Lax',
    ]);
  }
}
function current_user($refresh=false) {
  if ($refresh && !empty($_SESSION['user']['id']) && isset($GLOBALS['pdo'])) {
    $stmt = $GLOBALS['pdo']->prepare('SELECT * FROM users WHERE id=?');
    $stmt->execute([(int)$_SESSION['user']['id']]);
    $user = $stmt->fetch();
    if ($user) $_SESSION['user'] = $user;
  }
  return $_SESSION['user'] ?? null;
}
function require_login() {
  if (!current_user()) { header('Location: ' . BASE_URL . '/login.php'); exit; }
}
function require_admin() {
  require_login();
  if ((current_user()['role'] ?? 'user') !== 'admin') { http_response_code(403); echo "Forbidden"; exit; }
}
function csrf_token() {
  if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
  return $_SESSION['csrf'];
}
function check_csrf() {
  if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '')) { die('Bad CSRF token'); }
}
?>
