<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/discount_service.php';

ensure_session();
require_role($pdo, ['manager', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('discounts.php');
}

csrf_verify($_POST['csrf_token'] ?? null);

try {
    if (isset($_POST['toggle_discount'])) {
        $discountId = filter_input(INPUT_POST, 'discount_id', FILTER_VALIDATE_INT) ?: 0;
        if ($discountId <= 0) {
            set_flash_message('error', 'Некорректный идентификатор скидки.');
            redirect_to('discounts.php');
        }

        $stmt = $pdo->prepare('UPDATE discounts SET is_active = IF(is_active = 1, 0, 1) WHERE id = :id');
        $stmt->execute([':id' => $discountId]);

        set_flash_message('success', 'Статус активности скидки обновлён.');
        redirect_to('discounts.php');
    }

    if (isset($_POST['delete_discount'])) {
        $discountId = filter_input(INPUT_POST, 'discount_id', FILTER_VALIDATE_INT) ?: 0;
        if ($discountId <= 0) {
            set_flash_message('error', 'Некорректный идентификатор скидки.');
            redirect_to('discounts.php');
        }

        $stmt = $pdo->prepare('DELETE FROM discounts WHERE id = :id');
        $stmt->execute([':id' => $discountId]);

        set_flash_message('success', 'Скидка удалена.');
        redirect_to('discounts.php');
    }

    $rawPayload = [
        'scope_type'     => $_POST['scope_type'] ?? 'product',
        'product_id'     => $_POST['product_id'] ?? '',
        'category_id'    => $_POST['category_id'] ?? '',
        'discount_type'  => $_POST['discount_type'] ?? 'percent',
        'discount_value' => $_POST['discount_value'] ?? '',
        'starts_at'      => $_POST['starts_at'] ?? '',
        'ends_at'        => $_POST['ends_at'] ?? '',
        'is_active'      => $_POST['is_active'] ?? 0,
    ];

    $validation = validate_discount_payload($rawPayload);
    if (!$validation['ok']) {
        set_flash_message('error', (string)($validation['error'] ?? 'Ошибка валидации скидки.'), $rawPayload);
        redirect_to('discounts.php');
    }

    $d = $validation['normalized'];

    // Проверяем существование целевой сущности в БД и адекватность фиксированной суммы
    if ($d['scope_type'] === 'product' && $d['product_id'] !== null) {
        $pStmt = $pdo->prepare('SELECT id, title, price FROM products WHERE id = :id LIMIT 1');
        $pStmt->execute([':id' => $d['product_id']]);
        $prodRow = $pStmt->fetch();
        if (!$prodRow) {
            set_flash_message('error', 'Выбранная игра не найдена в каталоге.', $rawPayload);
            redirect_to('discounts.php');
        }

        $priceVal = (float)$prodRow['price'];
        if ($d['discount_type'] === 'fixed' && (float)$d['discount_value'] >= $priceVal) {
            set_flash_message(
                'error',
                'Фиксированная скидка должна быть меньше текущей цены игры (' . number_format($priceVal, 2, '.', ' ') . ' ₽).',
                $rawPayload
            );
            redirect_to('discounts.php');
        }
    } elseif ($d['scope_type'] === 'category' && $d['category_id'] !== null) {
        $cStmt = $pdo->prepare('SELECT id, name FROM categories WHERE id = :id LIMIT 1');
        $cStmt->execute([':id' => $d['category_id']]);
        if (!$cStmt->fetch()) {
            set_flash_message('error', 'Выбранная категория не найдена.', $rawPayload);
            redirect_to('discounts.php');
        }
    }

    $insertStmt = $pdo->prepare("
        INSERT INTO discounts
            (scope_type, product_id, category_id, discount_type, discount_value, starts_at, ends_at, is_active)
        VALUES
            (:scope_type, :product_id, :category_id, :discount_type, :discount_value, :starts_at, :ends_at, :is_active)
    ");
    $insertStmt->execute([
        ':scope_type'     => $d['scope_type'],
        ':product_id'     => $d['product_id'],
        ':category_id'    => $d['category_id'],
        ':discount_type'  => $d['discount_type'],
        ':discount_value' => $d['discount_value'],
        ':starts_at'      => $d['starts_at'],
        ':ends_at'        => $d['ends_at'],
        ':is_active'      => $d['is_active'],
    ]);

    set_flash_message('success', 'Правило скидки сохранено.');
    redirect_to('discounts.php');
} catch (Throwable $e) {
    error_log('discount_action error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    set_flash_message('error', 'Ошибка при сохранении скидки: ' . $e->getMessage());
    redirect_to('discounts.php');
}
