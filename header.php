<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
$u = current_user();
?>
<!doctype html>
<html lang="en" class="h-full">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <?php if ($u): ?><meta name="splitnest-csrf" content="<?= htmlspecialchars(csrf_token()) ?>"><?php endif; ?>
  <title><?= APP_NAME ?></title>
  <link rel="icon" href="<?= BASE_URL ?>/favicon.ico?v=2" sizes="any">
  <link rel="icon" type="image/png" href="<?= BASE_URL ?>/assets/icons/splitnest-icon-192.png?v=2">
  <link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/icons/apple-touch-icon.png?v=2">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/bills-mobile.css?v=4">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/support.css?v=20261127-inline4"></head>
<body class="min-h-screen bg-slate-900 text-slate-100 bills-shell" <?= $u ? 'data-user-id="'.(int)$u['id'].'" data-notify-app="'.(!empty($u['notify_app']) ? '1' : '0').'"' : '' ?>>
<header class="bg-slate-800 border-b border-slate-700">
  <div class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between">
    <a href="<?= BASE_URL ?>/index.php" class="font-semibold text-xl splitnest-brand">
      <img src="<?= BASE_URL ?>/assets/icons/splitnest-icon-192.png?v=2" alt="" aria-hidden="true">
      <span><?= APP_NAME ?></span>
    </a>
    <nav class="flex items-center gap-4">
      <?php if ($u): ?>
        <a class="hover:underline" href="<?= BASE_URL ?>/index.php">Dashboard</a>
        <a class="hover:underline" href="<?= BASE_URL ?>/expenses.php">Expenses</a>
        <a class="hover:underline" href="<?= BASE_URL ?>/settlements.php">Settlements</a>
        <a class="hover:underline" href="<?= BASE_URL ?>/recurring.php">Recurring</a>
        <a class="hover:underline" href="<?= BASE_URL ?>/data.php">Data</a>
        <a class="hover:underline" href="<?= BASE_URL ?>/household.php">Household</a>
        <a class="hover:underline" href="<?= BASE_URL ?>/profile.php">Settings</a>
        <?php if (($u['role'] ?? 'user') === 'admin'): ?>
          <a class="hover:underline" href="<?= BASE_URL ?>/periods.php">Periods</a>
          <a class="hover:underline" href="<?= BASE_URL ?>/users.php">Admin</a>
          <a class="hover:underline" href="<?= BASE_URL ?>/logs.php">Logs</a>
        <?php endif; ?>
        <a class="hover:underline" href="<?= BASE_URL ?>/logout.php">Logout</a>
      <?php else: ?>
        <a class="hover:underline" href="<?= BASE_URL ?>/login.php">Login</a>
        <?php if (defined('ALLOW_REGISTRATION') && ALLOW_REGISTRATION): ?>
          <a class="hover:underline" href="<?= BASE_URL ?>/register.php">Register</a>
        <?php endif; ?>
      <?php endif; ?>
    </nav>
  </div>
</header>
<main class="max-w-6xl mx-auto px-4 py-6">
