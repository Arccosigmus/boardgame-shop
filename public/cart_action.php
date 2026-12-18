<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/cart_service.php';
require_once __DIR__ . '/../source/promo_service.php';

ensure_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

csrf_verify($_POST['csrf_token'] ?? null);

$rawRedirect = trim((string)($_POST['redirect'] ?? ''));
$safeRedirect = (
    $rawRedirect !== ''
    && !str_contains($rawRedirect, '://')
    && !str_starts_with($rawRedirect, '//')
) ? $rawRedirect : null;

// Применение промокода
if (isset($_POST['apply_promo'])) {
    $promoInput = strtoupper(trim((string)($_POST['promo_code'] ?? '')));
    if ($promoInput === '') {
        cart_set_promo_code(null);
        set_flash_message('success', 'Промокод сброшен.');
    } else {
        cart_set_promo_code($promoInput);
        $rule = find_promo_code_record($pdo, $promoInput);
        if ($rule === null) {
            set_flash_message('error', 'Промокод «' . $promoInput . '» не найден.');
        } else {
            set_flash_message('success', 'Промокод «' . $promoInput . '» сохранён для заказа.');
        }
    }
    redirect_to($safeRedirect ?? 'cart.php');
}

// Сброс промокода
if (isset($_POST['clear_promo'])) {
    cart_set_promo_code(null);
    set_flash_message('success', 'Промокод удалён.');
    redirect_to($safeRedirect ?? 'cart.php');
}

// 1. Изменение количества позиции в корзине
if (isset($_POST['set_qty'])) {
    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT) ?: 0;
    $qtyRaw = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT);
    $qty = ($qtyRaw === false || $qtyRaw === null) ? 0 : (int)$qtyRaw;

    if ($productId <= 0) {
        set_flash_message('error', 'Некорректный товар.');
        redirect_to($safeRedirect ?? 'cart.php');
    }

    $result = cart_set_qty($pdo, $productId, $qty);
    set_flash_message($result['ok'] ? 'success' : 'error', $result['message']);
    redirect_to($safeRedirect ?? 'cart.php');
}

// 2. Удаление одной позиции из корзины
if (isset($_POST['remove'])) {
    $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT) ?: 0;
    if ($productId > 0) {
        cart_remove_product($productId);
        set_flash_message('success', 'Позиция удалена из корзины.');
    } else {
        set_flash_message('error', 'Некорректный товар.');
    }
    redirect_to($safeRedirect ?? 'cart.php');
}

// 3. Полная очистка корзины
if (isset($_POST['clear'])) {
    cart_clear();
    set_flash_message('success', 'Корзина очищена.');
    redirect_to($safeRedirect ?? 'cart.php');
}

// 4. Добавление товара в корзину (с витрины, страницы товара или по умолчанию)
$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT) ?: 0;
$qty = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT) ?: 1;
$qty = max(1, $qty);
$targetRedirect = $safeRedirect ?? 'index.php#catalog';

if ($productId <= 0) {
    set_flash_message('error', 'Некорректный товар.');
    redirect_to($targetRedirect);
}

$result = cart_add_product($pdo, $productId, $qty);
set_flash_message($result['ok'] ? 'success' : 'error', $result['message']);
redirect_to($targetRedirect);
