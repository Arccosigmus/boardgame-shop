<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/hero_service.php';

ensure_session();
require_login($pdo);

if (!can_edit_catalog($pdo)) {
    set_flash_message('error', 'Недостаточно прав для управления hero-слайдами.');
    redirect_to('account.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('hero_slides.php');
}

csrf_verify(isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : null);


$action = (string)($_POST['action'] ?? '');
$id = (int)($_POST['id'] ?? 0);

if ($action === 'save') {
    $existingId = $id > 0 ? $id : null;
    $res = save_hero_slide($pdo, $_POST, $_FILES, $existingId);
    if ($res['ok']) {
        set_flash_message('success', (string)$res['message']);
        redirect_to('hero_slides.php');
    }

    set_flash_message('error', (string)$res['error']);
    redirect_to($existingId ? ('hero_slides.php?edit=' . $existingId) : 'hero_slides.php');
}

if ($action === 'toggle') {
    if (toggle_hero_slide($pdo, $id)) {
        set_flash_message('success', 'Статус мини-странички обновлён.');
    } else {
        set_flash_message('error', 'Слайд не найден.');
    }
    redirect_to('hero_slides.php');
}

if ($action === 'delete') {
    if (delete_hero_slide($pdo, $id)) {
        set_flash_message('success', 'Мини-страничка удалена.');
    } else {
        set_flash_message('error', 'Слайд не найден.');
    }
    redirect_to('hero_slides.php');
}

set_flash_message('error', 'Неизвестное действие.');
redirect_to('hero_slides.php');
