<?php
declare(strict_types=1);

require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/discount_service.php';
require_once __DIR__ . '/promo_service.php';

/**
 * Возвращает массив [product_id => qty] из сессии.
 * @return array<int, int>
 */
function cart_items_raw(): array
{
    ensure_session();
    if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return [];
    }

    $clean = [];
    foreach ($_SESSION['cart'] as $productId => $qty) {
        $id = (int) $productId;
        $q = (int) $qty;
        if ($id > 0 && $q > 0) {
            $clean[$id] = $q;
        }
    }

    $_SESSION['cart'] = $clean;
    return $clean;
}

/**
 * Общее количество коробок в корзине (для шапки).
 */
function cart_total_qty(): int
{
    $total = 0;
    foreach (cart_items_raw() as $qty) {
        $total += $qty;
    }
    return $total;
}

/**
 * Сохраняет или сбрасывает промокод в сессии.
 */
function cart_set_promo_code(?string $code): void
{
    ensure_session();
    $clean = strtoupper(trim((string)$code));
    if ($clean === '') {
        unset($_SESSION['cart_promo_code']);
    } else {
        $_SESSION['cart_promo_code'] = $clean;
    }
}

function cart_get_promo_code(): ?string
{
    ensure_session();
    if (empty($_SESSION['cart_promo_code']) || !is_string($_SESSION['cart_promo_code'])) {
        return null;
    }
    $clean = strtoupper(trim($_SESSION['cart_promo_code']));
    return $clean !== '' ? $clean : null;
}

/**
 * Добавляет товар в корзину с проверкой актуального остатка stock в БД.
 * @return array{ok: bool, message: string}
 */
function cart_add_product(PDO $pdo, int $productId, int $addQty = 1): array
{
    if ($productId <= 0 || $addQty <= 0) {
        return ['ok' => false, 'message' => 'Некорректный товар или количество.'];
    }

    $stmt = $pdo->prepare(
        'SELECT id, title, stock, is_active
         FROM products
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $productId]);
    $product = $stmt->fetch();

    if (!$product || (int) $product['is_active'] !== 1) {
        return ['ok' => false, 'message' => 'Игра не найдена или снята с витрины.'];
    }

    $stock = (int) $product['stock'];
    if ($stock <= 0) {
        return ['ok' => false, 'message' => 'Этой игры сейчас нет в наличии.'];
    }

    $cart = cart_items_raw();
    $currentQty = $cart[$productId] ?? 0;
    $targetQty = $currentQty + $addQty;

    if ($targetQty > $stock) {
        $cart[$productId] = $stock;
        $_SESSION['cart'] = $cart;
        return [
            'ok' => false,
            'message' => 'В наличии только ' . $stock . ' шт. «' . (string) $product['title'] . '». В корзине установлен максимум.',
        ];
    }

    $cart[$productId] = $targetQty;
    $_SESSION['cart'] = $cart;

    return [
        'ok' => true,
        'message' => '«' . (string) $product['title'] . '» добавлена в корзину.',
    ];
}

/**
 * Устанавливает новое количество товара в корзине (0 удаляет позицию).
 * @return array{ok: bool, message: string}
 */
function cart_set_qty(PDO $pdo, int $productId, int $qty): array
{
    $cart = cart_items_raw();
    if (!isset($cart[$productId])) {
        return ['ok' => false, 'message' => 'Позиция не найдена в корзине.'];
    }

    if ($qty <= 0) {
        unset($cart[$productId]);
        $_SESSION['cart'] = $cart;
        return ['ok' => true, 'message' => 'Позиция удалена из корзины.'];
    }

    $stmt = $pdo->prepare(
        'SELECT title, stock, is_active
         FROM products
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $productId]);
    $product = $stmt->fetch();

    if (!$product || (int) $product['is_active'] !== 1 || (int) $product['stock'] <= 0) {
        unset($cart[$productId]);
        $_SESSION['cart'] = $cart;
        return ['ok' => false, 'message' => 'Товар больше недоступен и убран из корзины.'];
    }

    $stock = (int) $product['stock'];
    if ($qty > $stock) {
        $cart[$productId] = $stock;
        $_SESSION['cart'] = $cart;
        return [
            'ok' => false,
            'message' => 'Доступно только ' . $stock . ' шт. «' . (string) $product['title'] . '».',
        ];
    }

    $cart[$productId] = $qty;
    $_SESSION['cart'] = $cart;
    return ['ok' => true, 'message' => 'Количество обновлено.'];
}

function cart_remove_product(int $productId): void
{
    $cart = cart_items_raw();
    unset($cart[$productId]);
    $_SESSION['cart'] = $cart;
}

function cart_clear(): void
{
    ensure_session();
    unset($_SESSION['cart'], $_SESSION['cart_promo_code']);
}

/**
 * Собирает позиции корзины с актуальными данными из БД, скидками товаров и скидкой от суммы / промокодом.
 * @return array{
 *   items: array<int, array<string, mixed>>,
 *   total_qty: int,
 *   total_sum: float,
 *   items_subtotal: float,
 *   totals: array<string, mixed>,
 *   adjusted: bool
 * }
 */
function cart_get_details(PDO $pdo, ?string $promoCode = null): array
{
    $raw = cart_items_raw();
    $effectivePromo = $promoCode !== null ? $promoCode : cart_get_promo_code();

    if ($raw === []) {
        return [
            'items' => [],
            'total_qty' => 0,
            'total_sum' => 0.0,
            'items_subtotal' => 0.0,
            'totals' => calculate_cart_order_totals($pdo, 0.0, $effectivePromo),
            'adjusted' => false,
        ];
    }

    $ids = array_keys($raw);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare(
        "SELECT p.id, p.category_id, p.title, p.price, p.image_path, p.stock, p.is_active,
                c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON c.id = p.category_id
         WHERE p.id IN ({$placeholders})"
    );
    $stmt->execute($ids);
    $rows = $stmt->fetchAll();

    $byId = [];
    foreach ($rows as $row) {
        $byId[(int) $row['id']] = $row;
    }

    $discountsMap = fetch_active_discounts_map($pdo);

    $items = [];
    $totalQty = 0;
    $itemsSubtotal = 0.0;
    $adjusted = false;
    $nextCart = [];

    foreach ($raw as $id => $qty) {
        $product = $byId[$id] ?? null;
        if (!$product || (int) $product['is_active'] !== 1 || (int) $product['stock'] <= 0) {
            $adjusted = true;
            continue;
        }

        $stock = (int) $product['stock'];
        $actualQty = min($qty, $stock);
        if ($actualQty !== $qty) {
            $adjusted = true;
        }

        $pricing = resolve_product_pricing($product, $discountsMap);
        $unitPrice = (float) $pricing['final_price'];
        $basePrice = (float) $pricing['base_price'];
        $lineTotal = round($unitPrice * $actualQty, 2);

        $items[] = [
            'id'            => (int) $product['id'],
            'title'         => (string) $product['title'],
            'category_name' => (string) ($product['category_name'] ?? ''),
            'price'         => $unitPrice,
            'base_price'    => $basePrice,
            'has_discount'  => (bool) $pricing['has_discount'],
            'badge_text'    => (string) $pricing['badge_text'],
            'image_path'    => $product['image_path'] ?? null,
            'stock'         => $stock,
            'qty'           => $actualQty,
            'line_total'    => $lineTotal,
        ];

        $nextCart[$id] = $actualQty;
        $totalQty += $actualQty;
        $itemsSubtotal = round($itemsSubtotal + $lineTotal, 2);
    }

    $_SESSION['cart'] = $nextCart;

    $totals = calculate_cart_order_totals($pdo, $itemsSubtotal, $effectivePromo);

    return [
        'items'          => $items,
        'total_qty'      => $totalQty,
        'total_sum'      => (float) $totals['final_total'],
        'items_subtotal' => $itemsSubtotal,
        'totals'         => $totals,
        'adjusted'       => $adjusted,
    ];
}
