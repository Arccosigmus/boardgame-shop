<?php
declare(strict_types=1);

require_once __DIR__ . '/discount_service.php';
require_once __DIR__ . '/promo_service.php';

/**
 * Создаёт заказ и позиции order_items в транзакции со списанием остатков
 * и фиксацией цен со скидками.
 *
 * @param array<int, int> $cartItems [product_id => qty]
 * @return array{ok: bool, order_id?: int, total_amount?: float, public_token?: string, error?: string}
 */
function create_order_from_cart(
    PDO $pdo,
    ?int $userId,
    string $customerName,
    string $customerPhone,
    string $customerEmail,
    array $cartItems,
    ?string $promoCode = null
): array {
    if ($cartItems === []) {
        return ['ok' => false, 'error' => 'Корзина пуста.'];
    }

    try {
        $pdo->beginTransaction();

        $ids = array_keys($cartItems);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $lockStmt = $pdo->prepare("
            SELECT id, category_id, title, price, stock, is_active
            FROM products
            WHERE id IN ({$placeholders})
            FOR UPDATE
        ");
        $lockStmt->execute($ids);

        $dbProducts = [];
        foreach ($lockStmt->fetchAll() as $row) {
            $dbProducts[(int)$row['id']] = $row;
        }

        $discountsMap = fetch_active_discounts_map($pdo);

        $itemsSubtotal = 0.0;
        $orderLines = [];

        foreach ($cartItems as $pid => $requestedQty) {
            $pid = (int)$pid;
            $requestedQty = (int)$requestedQty;
            $prod = $dbProducts[$pid] ?? null;

            if (!$prod || (int)($prod['is_active'] ?? 1) !== 1) {
                throw new RuntimeException('Один из товаров в корзине больше недоступен.');
            }

            $availableStock = (int)$prod['stock'];
            if ($requestedQty <= 0 || $availableStock < $requestedQty) {
                throw new RuntimeException(
                    'Недостаточно остатков для «' . (string)$prod['title'] . '» (доступно: ' . $availableStock . ' шт.).'
                );
            }

            $pricing = resolve_product_pricing($prod, $discountsMap);
            $unitPrice = (float)$pricing['final_price'];
            $itemsSubtotal = round($itemsSubtotal + ($unitPrice * $requestedQty), 2);

            $orderLines[] = [
                'product_id'    => $pid,
                'product_title' => (string)$prod['title'],
                'price'         => number_format($unitPrice, 2, '.', ''),
                'qty'           => $requestedQty,
            ];
        }

        $totals = calculate_cart_order_totals($pdo, $itemsSubtotal, $promoCode);
        $finalTotal = (float)$totals['final_total'];
        $publicToken = bin2hex(random_bytes(16)); // 32 hex-символа

        $insertOrderStmt = $pdo->prepare("
            INSERT INTO orders
                (user_id, public_token, customer_name, customer_email, customer_phone, total_amount, status, payment_provider, fail_reason)
            VALUES
                (:user_id, :public_token, :customer_name, :customer_email, :customer_phone, :total_amount, 'pending', 'manual_test', NULL)
        ");
        $insertOrderStmt->execute([
            ':user_id'        => $userId,
            ':public_token' => $publicToken,
            ':customer_name'  => $customerName,
            ':customer_email' => $customerEmail,
            ':customer_phone' => $customerPhone,
            ':total_amount' => number_format($finalTotal, 2, '.', ''),
        ]);

        $newOrderId = (int)$pdo->lastInsertId();

        $insertItemStmt = $pdo->prepare("
            INSERT INTO order_items
                (order_id, product_id, product_title, price, qty)
            VALUES
                (:order_id, :product_id, :product_title, :price, :qty)
        ");

        $decrementStockStmt = $pdo->prepare("
            UPDATE products
            SET stock = stock - :qty
            WHERE id = :product_id AND stock >= :qty_check
        ");

        foreach ($orderLines as $line) {
            $insertItemStmt->execute([
                ':order_id'      => $newOrderId,
                ':product_id'    => $line['product_id'],
                ':product_title' => $line['product_title'],
                ':price'         => $line['price'],
                ':qty'           => $line['qty'],
            ]);

            $decrementStockStmt->execute([
                ':qty'        => $line['qty'],
                ':product_id' => $line['product_id'],
                ':qty_check'  => $line['qty'],
            ]);

            if ($decrementStockStmt->rowCount() !== 1) {
                throw new RuntimeException('Не удалось списать остаток по товару «' . $line['product_title'] . '».');
            }
        }

        $pdo->commit();

        return [
            'ok'           => true,
            'order_id'     => $newOrderId,
            'total_amount' => $finalTotal,
            'public_token' => $publicToken,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Меняет статус заказа ('pending', 'paid', 'failed') и синхронизирует остатки на складе.
 * При переходе в 'failed' возвращает товары из order_items в products.stock.
 * При выходе из 'failed' снова резервирует товары на складе.
 *
 * @return array{ok: bool, message: string}
 */
function update_order_status_with_stock(PDO $pdo, int $orderId, string $nextStatus, string $failReason = ''): array
{
    $allowed = ['pending', 'paid', 'failed'];
    if ($orderId <= 0 || !in_array($nextStatus, $allowed, true)) {
        return ['ok' => false, 'message' => 'Некорректные данные для обновления статуса заказа.'];
    }

    $cleanReason = trim($failReason);
    if ($nextStatus === 'failed' && $cleanReason === '') {
        $cleanReason = 'Отклонён в панели управления';
    }

    try {
        $pdo->beginTransaction();

        $ordStmt = $pdo->prepare("
            SELECT id, status, fail_reason
            FROM orders
            WHERE id = :id
            FOR UPDATE
        ");
        $ordStmt->execute([':id' => $orderId]);
        $order = $ordStmt->fetch();

        if (!$order) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Заказ #' . $orderId . ' не найден.'];
        }

        $currentStatus = (string)$order['status'];

        $itemsStmt = $pdo->prepare("
            SELECT product_id, product_title, qty
            FROM order_items
            WHERE order_id = :order_id
        ");
        $itemsStmt->execute([':order_id' => $orderId]);
        $items = $itemsStmt->fetchAll();

        // Возврат остатков при переходе в failed
        if ($currentStatus !== 'failed' && $nextStatus === 'failed' && $items !== []) {
            $restoreStmt = $pdo->prepare("
                UPDATE products
                SET stock = stock + :qty
                WHERE id = :product_id
            ");
            foreach ($items as $it) {
                $restoreStmt->execute([
                    ':qty'        => (int)$it['qty'],
                    ':product_id' => (int)$it['product_id'],
                ]);
            }
        }

        // Повторное списание остатков при возврате из failed в pending/paid
        if ($currentStatus === 'failed' && $nextStatus !== 'failed' && $items !== []) {
            $reserveStmt = $pdo->prepare("
                UPDATE products
                SET stock = stock - :qty
                WHERE id = :product_id AND stock >= :qty_check
            ");
            foreach ($items as $it) {
                $qty = (int)$it['qty'];
                $pid = (int)$it['product_id'];
                $reserveStmt->execute([
                    ':qty'        => $qty,
                    ':product_id' => $pid,
                    ':qty_check'  => $qty,
                ]);
                if ($reserveStmt->rowCount() !== 1) {
                    throw new RuntimeException(
                        'Недостаточно остатков на складе для возврата заказа #' . $orderId . ' по позиции «' . (string)$it['product_title'] . '».'
                    );
                }
            }
        }

        $finalReason = $nextStatus === 'failed' ? $cleanReason : null;

        $updStmt = $pdo->prepare("
            UPDATE orders
            SET status = :status,
                fail_reason = :fail_reason
            WHERE id = :id
        ");
        $updStmt->execute([
            ':status'      => $nextStatus,
            ':fail_reason' => $finalReason,
            ':id'          => $orderId,
        ]);

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => 'Статус заказа #' . $orderId . ' обновлён на «' . $nextStatus . '».',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'message' => $e->getMessage()];
    }
}

/**
 * Загружает позиции заказа (order_items) сгруппированными по order_id.
 *
 * @param array<int, int> $orderIds
 * @return array<int, array<int, array<string, mixed>>>
 */
function fetch_order_items_grouped(PDO $pdo, array $orderIds): array
{
    if ($orderIds === []) {
        return [];
    }

    $cleanIds = array_values(array_unique(array_map('intval', $orderIds)));
    $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));

    $stmt = $pdo->prepare("
        SELECT id, order_id, product_id, product_title, price, qty
        FROM order_items
        WHERE order_id IN ({$placeholders})
        ORDER BY id ASC
    ");
    $stmt->execute($cleanIds);

    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $oid = (int)$row['order_id'];
        $grouped[$oid][] = $row;
    }

    return $grouped;
}
