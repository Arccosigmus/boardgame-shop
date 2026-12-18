<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/cart_service.php';

ensure_session();
require_login($pdo);

$user = current_user($pdo);
if ($user === null) {
    redirect_to('login.php');
}

$userId = (int)($user['id'] ?? 0);
$userEmail = trim((string)($user['email'] ?? ''));
$userRole = (string)($user['role'] ?? 'client');

$fullUser = $user;
if ($userId > 0) {
    $uStmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $uStmt->execute([':id' => $userId]);
    $rowUser = $uStmt->fetch();
    if (is_array($rowUser)) {
        $fullUser = array_merge($fullUser, $rowUser);
    }
}

$userOrders = [];
try {
    if ($userId > 0 && $userEmail !== '') {
        $oStmt = $pdo->prepare("
            SELECT id, customer_name, total_amount, status, fail_reason, created_at
            FROM orders
            WHERE user_id = :user_id
               OR (user_id IS NULL AND LOWER(TRIM(customer_email)) = LOWER(TRIM(:email)))
            ORDER BY id DESC
        ");
        $oStmt->execute([
            ':user_id' => $userId,
            ':email'   => $userEmail,
        ]);
        $userOrders = $oStmt->fetchAll();
    } elseif ($userId > 0) {
        $oStmt = $pdo->prepare("
            SELECT id, customer_name, total_amount, status, fail_reason, created_at
            FROM orders
            WHERE user_id = :user_id
            ORDER BY id DESC
        ");
        $oStmt->execute([':user_id' => $userId]);
        $userOrders = $oStmt->fetchAll();
    }
} catch (Throwable $e) {
    if ($userEmail !== '') {
        $oStmt = $pdo->prepare("
            SELECT id, customer_name, total_amount, status, fail_reason, created_at
            FROM orders
            WHERE LOWER(TRIM(customer_email)) = LOWER(TRIM(:email))
            ORDER BY id DESC
        ");
        $oStmt->execute([':email' => $userEmail]);
        $userOrders = $oStmt->fetchAll();
    }
}

$ordersCount = count($userOrders);
$ordersSum = 0.0;
foreach ($userOrders as $ord) {
    if ((string)($ord['status'] ?? '') !== 'failed') {
        $ordersSum += (float)($ord['total_amount'] ?? 0);
    }
}
$recentOrders = array_slice($userOrders, 0, 5);

$roleLabels = [
    'client'  => 'Покупатель клуба',
    'manager' => 'Менеджер каталога',
    'admin'   => 'Администратор',
];
$statusLabels = [
    'pending' => 'Ожидает обработки',
    'paid'    => 'Оплачен',
    'failed'  => 'Отклонён / ошибка',
];
$cartQty = cart_total_qty();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Личный кабинет — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-lounge">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'account'); ?>
        </div>
    </header>

    <main class="catalog-section page-main">
        <div class="container page-stack">
            <div class="section-head section-head--flush">
                <h1 class="section-title">Личный кабинет</h1>
                <span class="section-count"><?= e((string)($fullUser['username'] ?? '')) ?> • <?= e($roleLabels[$userRole] ?? $userRole) ?></span>
            </div>

            <?= render_flash_alert() ?>

            <section class="panel-card panel-card--lg">
                <div class="panel-card__header">
                    <div>
                        <h2 class="panel-card__heading">Профиль пользователя</h2>
                        <p class="panel-card__lead">
                            Основные данные учётной записи, текущий статус доступа и управление сессией.
                        </p>
                    </div>
                    <span class="meta-pill">ID #<?= $userId ?></span>
                </div>

                <div class="profile-grid">
                    <div class="info-tile">
                        <div class="info-tile__label">Логин</div>
                        <div class="info-tile__value"><?= e((string)($fullUser['username'] ?? '')) ?></div>
                    </div>

                    <div class="info-tile">
                        <div class="info-tile__label">E-mail</div>
                        <div class="info-tile__value"><?= e($userEmail !== '' ? $userEmail : 'Не указан') ?></div>
                    </div>

                    <div class="info-tile">
                        <div class="info-tile__label">Роль в системе</div>
                        <div class="info-tile__value"><?= e($roleLabels[$userRole] ?? $userRole) ?></div>
                    </div>

                    <div class="info-tile">
                        <div class="info-tile__label">Состояние аккаунта</div>
                        <div class="info-tile__value">
                            <?= ((int)($fullUser['is_active'] ?? 1) === 1) ? 'Активен' : 'Ограничен' ?>
                        </div>
                    </div>
                </div>

                <div class="profile-footer">
                    <div class="profile-footer__note">
                        <?php if (!empty($fullUser['created_at'])): ?>
                            Дата регистрации: <strong><?= e((string)$fullUser['created_at']) ?></strong>
                        <?php else: ?>
                            Учётная запись активна и готова к оформлению заказов.
                        <?php endif; ?>
                    </div>

                    <div class="profile-footer__actions">
                        <a href="index.php#catalog" class="btn btn-ghost btn-sm">В каталог</a>
                        <?php if (can_edit_catalog($pdo) || can_manage_users($pdo)): ?>
                            <a href="staff.php" class="btn btn-primary btn-sm">Открыть админку</a>
                        <?php endif; ?>
                        <form
                            method="POST"
                            action="logout.php"
                            class="inline-form"
                            onsubmit="return confirm('Вы действительно хотите выйти из аккаунта?');"
                        >
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-danger btn-sm">Выйти из аккаунта</button>
                        </form>
                    </div>
                </div>
            </section>

            <section class="panel-card panel-card--lg">
                <div class="panel-card__header">
                    <div>
                        <h2 class="panel-card__heading">Мои заказы и корзина</h2>
                        <p class="panel-card__lead">
                            Сводка по оформленным заказам, текущее состояние корзины и последние покупки.
                        </p>
                    </div>
                    <div class="panel-card__header-actions">
                        <a href="cart.php" class="btn btn-ghost btn-sm">Корзина<?= $cartQty > 0 ? ' (' . $cartQty . ')' : '' ?></a>
                        <a href="my_orders.php" class="btn btn-primary btn-sm">Все заказы</a>
                    </div>
                </div>

                <div class="metrics-grid metrics-grid--spaced">
                    <div class="metric-card">
                        <div class="metric-card__value"><?= $ordersCount ?></div>
                        <div class="metric-card__label">Оформлено заказов</div>
                    </div>

                    <div class="metric-card">
                        <div class="metric-card__value"><?= $cartQty ?> шт.</div>
                        <div class="metric-card__label">Коробок в корзине</div>
                    </div>

                    <div class="metric-card">
                        <div class="metric-card__value"><?= number_format($ordersSum, 2, '.', ' ') ?> ₽</div>
                        <div class="metric-card__label">Сумма активных заказов</div>
                    </div>
                </div>

                <?php if ($recentOrders === []): ?>
                    <div class="empty-state empty-state--compact">
                        <p class="empty-state__text--reset">У вас пока нет оформленных заказов.</p>
                        <div class="empty-state__action">
                            <a href="index.php#catalog" class="btn btn-primary btn-sm">Подобрать игру в каталоге</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>№ заказа</th>
                                    <th>Дата</th>
                                    <th>Получатель</th>
                                    <th>Статус</th>
                                    <th class="th-right">Сумма</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentOrders as $ord): ?>
                                    <?php $st = (string)($ord['status'] ?? 'pending'); ?>
                                    <tr>
                                        <td class="col-nowrap col-tabular">#<?= (int)$ord['id'] ?></td>
                                        <td class="col-nowrap col-date">
                                            <?= e((string)($ord['created_at'] ?? '')) ?>
                                        </td>
                                        <td><?= e((string)($ord['customer_name'] ?? '')) ?></td>
                                        <td class="col-nowrap"><?= e($statusLabels[$st] ?? $st) ?></td>
                                        <td class="col-price"><?= number_format((float)$ord['total_amount'], 2, '.', ' ') ?> ₽</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <section class="panel-card panel-card--lg">
                <div class="panel-card__section-sub">
                    <h2 class="panel-card__heading">Быстрые разделы магазина</h2>
                    <p class="panel-card__lead">
                        Удобные переходы к подбору игр, оформлению покупки и просмотру истории заказов.
                    </p>
                </div>

                <div class="shortcuts-grid">
                    <div class="shortcut-card">
                        <div class="shortcut-card__title">Каталог настольных игр</div>
                        <p class="shortcut-card__desc">
                            Фильтруйте игры по жанру, числу игроков и цене, открывайте карточки с подробностями и похожими коробками.
                        </p>
                        <div class="shortcut-card__footer">
                            <a href="index.php#catalog" class="btn btn-ghost btn-sm">Открыть каталог</a>
                        </div>
                    </div>

                    <div class="shortcut-card">
                        <div class="shortcut-card__title">Корзина и оформление</div>
                        <p class="shortcut-card__desc">
                            Проверяйте количество коробок с учётом остатков на складе и оформляйте заказ в пару кликов.
                        </p>
                        <div class="shortcut-card__footer">
                            <a href="cart.php" class="btn btn-ghost btn-sm">Перейти в корзину</a>
                        </div>
                    </div>

                    <div class="shortcut-card">
                        <div class="shortcut-card__title">История заказов</div>
                        <p class="shortcut-card__desc">
                            Смотрите все заказы, привязанные к вашему аккаунту, даты оформления, суммы и текущие статусы.
                        </p>
                        <div class="shortcut-card__footer">
                            <a href="my_orders.php" class="btn btn-ghost btn-sm">Смотреть историю</a>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>
    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Личный кабинет</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>