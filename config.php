<?php
define('DB_HOST', getenv('SPLITNEST_DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('SPLITNEST_DB_NAME') ?: 'splitnest');
define('DB_USER', getenv('SPLITNEST_DB_USER') ?: 'splitnest');
define('DB_PASS', getenv('SPLITNEST_DB_PASS') ?: '');
define('APP_NAME', 'SplitNest');
define('APP_VERSION', '1.0.6');
define('BASE_URL', getenv('SPLITNEST_BASE_URL') ?: '');
define('UPLOAD_DIR', __DIR__ . '/uploads');
define('UPLOAD_URL', BASE_URL . '/uploads');
define('SESSION_COOKIE_NAME', 'hbs_session');
define('SESSION_LIFETIME_SECONDS', 60 * 60 * 24 * 30);
define('ALLOW_REGISTRATION', true);
define('MAIL_FROM', getenv('SPLITNEST_MAIL_FROM') ?: 'splitnest@example.com');
?>
