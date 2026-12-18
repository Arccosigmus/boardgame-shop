<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';

ensure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

csrf_verify($_POST['csrf_token'] ?? null);

logout_user();
set_flash_message('success', 'Вы вышли из аккаунта.');
redirect_to('index.php');