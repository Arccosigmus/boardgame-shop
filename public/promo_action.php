<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/promo_service.php';

ensure_session();
require_role($pdo, ['manager', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('promocodes.php');
}

csrf_verify($_POST['csrf_token'] ?? null);

try {
    if (isset($_POST['toggle_promo'])) {
        $promoId = filter_input(INPUT_POST, 'promo_id', FILTER_VALIDATE_INT) ?: 0;
        if ($promoId <= 0) {
            set_flash_message('error', 'Некорректный идентификатор промокода.');
            redirect_to('promocodes.php');
        }

        $stmt = $pdo->prepare('UPDATE promo_codes SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id');
        $stmt->execute([':id' => $promoId]);

        set_flash_message('success', 'Статус промокода обновлён.');
        redirect_to('promocodes.php');
    }

    if (isset($_POST['delete_promo'])) {
        $promoId = filter_input(INPUT_POST, 'promo_id', FILTER_VALIDATE_INT) ?: 0;
        if ($promoId <= 0) {
            set_flash_message('error', 'Некорректный идентификатор промокода.');
            redirect_to('promocodes.php');
        }

        $stmt = $pdo->prepare('DELETE FROM promo_codes WHERE id = :id');
        $stmt->execute([':id' => $promoId]);

        set_flash_message('success', 'Промокод удалён.');
        redirect_to('promocodes.php');
    }

    $rawPayload = [
        'code'           => $_POST['code'] ?? '',
        'discount_type'  => $_POST['discount_type'] ?? 'percent',
        'discount_value' => $_POST['discount_value'] ?? '',
        'min_amount'     => $_POST['min_amount'] ?? '0',
        'starts_at'      => $_POST['starts_at'] ?? '',
        'ends_at'        => $_POST['ends_at'] ?? '',
        'is_active'      => $_POST['is_active'] ?? 0,
    ];

    $validation = validate_promo_payload($rawPayload);
    if (!$validation['ok']) {
        set_flash_message('error', (string)($validation['error'] ?? 'Ошибка валидации промокода.'), $rawPayload);
        redirect_to('promocodes.php');
    }

    $p = $validation['normalized'];

    $checkStmt = $pdo->prepare('SELECT id FROM promo_codes WHERE code = :code LIMIT 1');
    $checkStmt->execute([':code' => $p['code']]);
    if ($checkStmt->fetch()) {
        set_flash_message('error', 'Промокод «' . (string)$p['code'] . '» уже существует.', $rawPayload);
        redirect_to('promocodes.php');
    }

    $insStmt = $pdo->prepare("
        INSERT INTO promo_codes
            (code, discount_type, discount_value, min_amount, starts_at, ends_at, is_active)
        VALUES
            (:code, :discount_type, :discount_value, :min_amount, :starts_at, :ends_at, :is_active)
    ");
    $insStmt->execute([
        ':code'           => $p['code'],
        ':discount_type'  => $p['discount_type'],
        ':discount_value' => $p['discount_value'],
        ':min_amount'     => $p['min_amount'],
        ':starts_at'      => $p['starts_at'],
        ':ends_at'        => $p['ends_at'],
        ':is_active'      => $p['is_active'],
    ]);

    set_flash_message('success', 'Промокод «' . (string)$p['code'] . '» создан.');
    redirect_to('promocodes.php');
} catch (Throwable $e) {
    error_log('promo_action error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    set_flash_message('error', 'Ошибка при сохранении промокода: ' . $e->getMessage());
    redirect_to('promocodes.php');
}
