<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/order_service.php';

ensure_session();
require_role($pdo, ['manager', 'admin']);

$allowedStatuses = ['all', 'pending', 'paid', 'failed'];
$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = 'all';
}

$searchQuery = trim((string)($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify($_POST['csrf_token'] ?? null);

    $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT) ?: 0;
    $targetStatus = (string)($_POST['target_status'] ?? '');
    $failReason = trim((string)($_POST['fail_reason'] ?? ''));

    $redirectBack = 'orders.php';
    $qs = [];
    if ($statusFilter !== 'all') {
        $qs['status'] = $statusFilter;
    }
    if ($searchQuery !== '') {
        $qs['q'] = $searchQuery;
    }
    if ($qs !== []) {
        $redirectBack .= '?' . http_build_query($qs);
    }

    $res = update_order_status_with_stock($pdo, $orderId, $targetStatus, $failReason);
    set_flash_message($res['ok'] ? 'success' : 'error', $res['message']);
    redirect_to($redirectBack);
}

$where = [];
$params = [];

if ($statusFilter !== 'all') {
    $where[] = 'o.status = :status';
    $params[':status'] = $statusFilter;
}

if ($searchQuery !== '') {
    $digitsOnly = preg_replace('/\D+/', '', $searchQuery) ?? '';
    $conds = [
        'o.customer_name LIKE :q_text',
        'o.customer_email LIKE :q_text',
        'COALESCE(o.customer_phone, \'\') LIKE :q_text',
    ];
    $params[':q_text'] = '%' . $searchQuery . '%';

    if ($digitsOnly !== '' && ctype_digit($digitsOnly)) {
        $conds[] = 'o.id = :q_id';
        $params[':q_id'] = (int)$digitsOnly;
    }

    $where[] = '(' . implode(' OR ', $conds) . ')';
}

$sql = "
    SELECT o.id, o.user_id, o.customer_name, o.customer_email, o.customer_phone,
           o.total_amount, o.status, o.payment_provider, o.payment_ref,
           o.fail_reason, o.tg_chat_id, o.created_at,
           u.username AS account_username
    FROM orders o
    LEFT JOIN users u ON u.id = o.user_id
";

if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY o.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

$orderIds = array_map(static fn(array $r): int => (int)$r['id'], $orders);
$itemsByOrder = fetch_order_items_grouped($pdo, $orderIds);

$statusBadges = [
    'pending' => ['label' => 'Ожидает (pending)', 'class' => 'status-badge--pending'],
    'paid'    => ['label' => 'Оплачен (paid)', 'class' => 'status-badge--active'],
    'failed'  => ['label' => 'Отклонён (failed)', 'class' => 'status-badge--blocked'],
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление заказами — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-industrial">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'staff'); ?>
        </div>
    </header>

    <main class="catalog-section page-main">
        <div class="container page-stack">
            <div class="admin-head">
                <div>
                    <a href="staff.php" class="btn btn-ghost btn-sm">← В панель управления</a>
                    <h1 class="section-title admin-head__title">Управление заказами</h1>
                </div>
                <div class="admin-head__counter">
                    Найдено заказов: <strong><?= count($orders) ?></strong>
                </div>
            </div>

            <?= render_flash_alert() ?>

            <form method="GET" action="orders.php" class="orders-filters">
                <input
                    type="text"
                    name="q"
                    class="input orders-filters__search"
                    placeholder="Поиск по № заказа, имени, e-mail или телефону..."
                    value="<?= e($searchQuery) ?>"
                >

                <select name="status" class="select orders-filters__status">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>Все статусы</option>
                    <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>pending (ожидает)</option>
                    <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>paid (оплачен)</option>
                    <option value="failed" <?= $statusFilter === 'failed' ? 'selected' : '' ?>>failed (отклонён)</option>
                </select>

                <button type="submit" class="btn btn-primary btn-sm">Применить</button>
                <a href="orders.php" class="btn btn-ghost btn-sm">Сбросить</a>
            </form>

            <div class="table-wrap table-wrap--card">
                <table>
                    <thead>
                        <tr>
                            <th>№ / Дата</th>
                            <th>Клиент</th>
                            <th>Состав заказа</th>
                            <th>Статус</th>
                            <th class="th-right">Сумма</th>
                            <th>Обработка</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($orders === []): ?>
                            <tr>
                                <td colspan="6" class="td-empty">
                                    Заказы по заданным условиям не найдены.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($orders as $ord): ?>
                                <?php
                                $oid = (int)$ord['id'];
                                $st = (string)($ord['status'] ?? 'pending');
                                $badge = $statusBadges[$st] ?? ['label' => $st, 'class' => 'status-badge--pending'];
                                $lineItems = $itemsByOrder[$oid] ?? [];
                                ?>
                                <tr>
                                    <td class="col-nowrap">
                                        <div class="row-title">#<?= $oid ?></div>
                                        <div class="col-date"><?= e((string)($ord['created_at'] ?? '')) ?></div>
                                        <?php if (!empty($ord['payment_provider'])): ?>
                                            <div class="row-subtitle">Провайдер: <?= e((string)$ord['payment_provider']) ?></div>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div class="row-title--strong"><?= e((string)$ord['customer_name']) ?></div>
                                        <div class="row-subtitle"><?= e((string)$ord['customer_email']) ?></div>
                                        <?php if (!empty($ord['customer_phone'])): ?>
                                            <div class="row-subtitle"><?= e((string)$ord['customer_phone']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($ord['account_username'])): ?>
                                            <div class="row-stock">Аккаунт: <?= e((string)$ord['account_username']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($ord['tg_chat_id'])): ?>
                                            <div class="row-stock">TG Chat ID: <?= (int)$ord['tg_chat_id'] ?></div>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($lineItems === []): ?>
                                            <span class="no-photo-label">Позиции не зафиксированы (старый заказ)</span>
                                        <?php else: ?>
                                            <ul class="order-cell-items">
                                                <?php foreach ($lineItems as $it): ?>
                                                    <li>
                                                        <?= e((string)$it['product_title']) ?> × <strong><?= (int)$it['qty'] ?></strong>
                                                        <span class="row-stock">(<?= number_format((float)$it['price'], 2, '.', ' ') ?> ₽)</span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </td>

                                    <td class="col-nowrap">
                                        <span class="status-badge <?= e($badge['class']) ?>">
                                            <?= e($badge['label']) ?>
                                        </span>
                                        <?php if (!empty($ord['fail_reason'])): ?>
                                            <div class="row-fail">Причина: <?= e((string)$ord['fail_reason']) ?></div>
                                        <?php endif; ?>
                                    </td>

                                    <td class="col-price">
                                        <?= number_format((float)$ord['total_amount'], 2, '.', ' ') ?> ₽
                                    </td>

                                    <td>
                                        <div class="order-actions-stack">
                                            <?php if ($st !== 'paid'): ?>
                                                <form method="POST" action="orders.php" class="inline-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                                    <input type="hidden" name="target_status" value="paid">
                                                    <button type="submit" class="btn btn-primary btn-sm">Подтвердить оплату</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($st !== 'failed'): ?>
                                                <form method="POST" action="orders.php" class="order-fail-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                                    <input type="hidden" name="target_status" value="failed">
                                                    <input
                                                        type="text"
                                                        name="fail_reason"
                                                        class="input input--reason"
                                                        placeholder="Причина отмены..."
                                                        value="<?= e((string)($ord['fail_reason'] ?? '')) ?>"
                                                    >
                                                    <button type="submit" class="btn btn-danger btn-sm">Отклонить</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($st === 'failed'): ?>
                                                <form method="POST" action="orders.php" class="inline-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                                    <input type="hidden" name="target_status" value="pending">
                                                    <button type="submit" class="btn btn-ghost btn-sm">Вернуть в pending</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Управление заказами</span>
            <span>Статусы: pending / paid / failed • Автовозврат остатков</span>
        </div>
    </footer>
</body>
</html>
