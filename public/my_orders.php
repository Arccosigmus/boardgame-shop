<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/order_service.php';

ensure_session();
require_login($pdo);

$user = current_user($pdo);
$userId = (int)($user['id'] ?? 0);
$userEmail = trim((string)($user['email'] ?? ''));

$myOrders = [];

if ($userId > 0 && $userEmail !== '') {
    $stmt = $pdo->prepare("
        SELECT id, user_id, customer_name, customer_email, total_amount, status, fail_reason, created_at
        FROM orders
        WHERE user_id = :user_id
           OR (user_id IS NULL AND LOWER(TRIM(customer_email)) = LOWER(TRIM(:email)))
        ORDER BY id DESC
    ");
    $stmt->execute([
        ':user_id' => $userId,
        ':email'   => $userEmail,
    ]);
    $myOrders = $stmt->fetchAll();
} elseif ($userId > 0) {
    $stmt = $pdo->prepare("
        SELECT id, user_id, customer_name, customer_email, total_amount, status, fail_reason, created_at
        FROM orders
        WHERE user_id = :user_id
        ORDER BY id DESC
    ");
    $stmt->execute([':user_id' => $userId]);
    $myOrders = $stmt->fetchAll();
} elseif ($userEmail !== '') {
    $stmt = $pdo->prepare("
        SELECT id, user_id, customer_name, customer_email, total_amount, status, fail_reason, created_at
        FROM orders
        WHERE LOWER(TRIM(customer_email)) = LOWER(TRIM(:email))
        ORDER BY id DESC
    ");
    $stmt->execute([':email' => $userEmail]);
    $myOrders = $stmt->fetchAll();
}

$orderIds = array_map(static fn(array $r): int => (int)$r['id'], $myOrders);
$itemsByOrder = fetch_order_items_grouped($pdo, $orderIds);

$statusLabels = [
    'pending' => 'Ожидает оплаты / обработки',
    'paid'    => 'Оплачен',
    'failed'  => 'Ошибка / отклонён',
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Мои заказы — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'orders'); ?>
        </div>
    </header>

    <main class="catalog-section page-main">
        <div class="container">
            <div class="section-head">
                <h1 class="section-title">Мои заказы</h1>
                <span class="section-count">Заказов: <?= count($myOrders) ?></span>
            </div>

            <?= render_flash_alert() ?>

            <?php if ($myOrders === []): ?>
                <div class="empty-state">
                    <p>У вас пока нет оформленных заказов.</p>
                    <div class="empty-state__action">
                        <a href="index.php#catalog" class="btn btn-primary btn-sm">Перейти в каталог</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>№ заказа</th>
                                <th>Дата</th>
                                <th>Получатель и состав</th>
                                <th>Статус</th>
                                <th class="th-right">Сумма</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($myOrders as $order): ?>
                                <?php
                                $st = (string)($order['status'] ?? 'pending');
                                $stText = $statusLabels[$st] ?? $st;
                                $oid = (int)$order['id'];
                                ?>
                                <tr>
                                    <td class="col-nowrap">#<?= $oid ?></td>
                                    <td class="col-nowrap col-date">
                                        <?= e((string)($order['created_at'] ?? '')) ?>
                                    </td>
                                    <td>
                                        <div class="row-title--strong"><?= e((string)$order['customer_name']) ?></div>

                                        <?php if (!empty($itemsByOrder[$oid])): ?>
                                            <ul class="order-cell-items">
                                                <?php foreach ($itemsByOrder[$oid] as $it): ?>
                                                    <li>
                                                        <?= e((string)$it['product_title']) ?> × <strong><?= (int)$it['qty'] ?></strong>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>

                                        <?php if (!empty($order['fail_reason'])): ?>
                                            <div class="row-fail">
                                                Причина: <?= e((string)$order['fail_reason']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-nowrap"><?= e($stText) ?></td>
                                    <td class="col-price">
                                        <?= number_format((float)$order['total_amount'], 2, '.', ' ') ?> ₽
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • История заказов</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>
