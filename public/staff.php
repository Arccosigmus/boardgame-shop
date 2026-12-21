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

$canManageCatalog = can_edit_catalog($pdo);
$canManageUsers = can_manage_users($pdo);

if (!$canManageCatalog && !$canManageUsers) {
    set_flash_message('error', 'Недостаточно прав для доступа к панели управления.');
    redirect_to('account.php');
}

$user = current_user($pdo);
$userRole = (string)($user['role'] ?? '');

$catalogStats = [
    'total'     => 0,
    'active'    => 0,
    'hidden'    => 0,
    'low_stock' => 0,
];

$ordersStats = [
    'total'   => 0,
    'pending' => 0,
    'paid'    => 0,
    'failed'  => 0,
    'sum'     => 0.0,
];

$discountsStats = [
    'total'    => 0,
    'active'   => 0,
    'disabled' => 0,
];

$promoStats = [
    'total'    => 0,
    'active'   => 0,
    'disabled' => 0,
];

if ($canManageCatalog) {
    $cStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS hidden,
            SUM(CASE WHEN is_active = 1 AND stock <= 3 THEN 1 ELSE 0 END) AS low_stock
        FROM products
    ");
    $cRow = $cStmt->fetch();
    if (is_array($cRow)) {
        $catalogStats = [
            'total'     => (int)($cRow['total'] ?? 0),
            'active'    => (int)($cRow['active'] ?? 0),
            'hidden'    => (int)($cRow['hidden'] ?? 0),
            'low_stock' => (int)($cRow['low_stock'] ?? 0),
        ];
    }

    $oStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS paid,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS failed,
            COALESCE(SUM(CASE WHEN status != 'failed' THEN total_amount ELSE 0 END), 0) AS sum_amount
        FROM orders
    ");
    $oRow = $oStmt->fetch();
    if (is_array($oRow)) {
        $ordersStats = [
            'total'   => (int)($oRow['total'] ?? 0),
            'pending' => (int)($oRow['pending'] ?? 0),
            'paid'    => (int)($oRow['paid'] ?? 0),
            'failed'  => (int)($oRow['failed'] ?? 0),
            'sum'     => (float)($oRow['sum_amount'] ?? 0),
        ];
    }

    $dStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS disabled
        FROM discounts
    ");
    $dRow = $dStmt->fetch();
    if (is_array($dRow)) {
        $discountsStats = [
            'total'    => (int)($dRow['total'] ?? 0),
            'active'   => (int)($dRow['active'] ?? 0),
            'disabled' => (int)($dRow['disabled'] ?? 0),
        ];
    }

    $pStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS disabled
        FROM promo_codes
    ");
    $pRow = $pStmt->fetch();
    if (is_array($pRow)) {
        $promoStats = [
            'total'    => (int)($pRow['total'] ?? 0),
            'active'   => (int)($pRow['active'] ?? 0),
            'disabled' => (int)($pRow['disabled'] ?? 0),
        ];
    }

    $heroStats = fetch_hero_stats($pdo);

}

$usersStats = [
    'total'  => 0,
    'active' => 0,
    'staff'  => 0,
];

if ($canManageUsers) {
    $usStmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN role IN ('manager', 'admin') THEN 1 ELSE 0 END) AS staff
        FROM users
    ");
    $usRow = $usStmt->fetch();
    if (is_array($usRow)) {
        $usersStats = [
            'total'  => (int)($usRow['total'] ?? 0),
            'active' => (int)($usRow['active'] ?? 0),
            'staff'  => (int)($usRow['staff'] ?? 0),
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Панель управления — Настольный клуб</title>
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
            <div class="section-head section-head--flush">
                <h1 class="section-title">Панель менеджера и администратора</h1>
                <span class="section-count">Уровень доступа: <?= e($userRole) ?></span>
            </div>

            <?= render_flash_alert() ?>

            <?php if ($canManageCatalog): ?>
                <section class="panel-card panel-card--lg">
                    <div class="panel-card__header">
                        <div>
                            <h2 class="panel-card__heading">Каталог настольных игр</h2>
                            <p class="panel-card__lead">
                                Создание карточек, редактирование цен и остатков, загрузка/удаление обложек и переключение видимости на витрине.
                            </p>
                        </div>
                        <div class="panel-card__header-actions">
                            <a href="manage.php" class="btn btn-primary btn-sm">Открыть таблицу каталога</a>
                            <a href="add.php" class="btn btn-ghost btn-sm">+ Добавить игру</a>
                        </div>
                    </div>

                    <div class="metrics-grid">
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $catalogStats['total'] ?></div>
                            <div class="metric-card__label">Всего игр в БД</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $catalogStats['active'] ?></div>
                            <div class="metric-card__label">Активных на витрине</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $catalogStats['hidden'] ?></div>
                            <div class="metric-card__label">Скрытых позиций</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $catalogStats['low_stock'] ?></div>
                            <div class="metric-card__label">Мало на складе (≤ 3 шт.)</div>
                        </div>
                    </div>
                </section>

                <section class="panel-card panel-card--lg">
                    <div class="panel-card__header">
                        <div>
                            <h2 class="panel-card__heading">Скидки и акции</h2>
                            <p class="panel-card__lead">
                                Управление скидками на отдельные игры и категории, сроками действия и статусом активности.
                            </p>
                        </div>
                        <div class="panel-card__header-actions">
                            <a href="discounts.php" class="btn btn-primary btn-sm">Управление скидками</a>
                        </div>
                    </div>

                    <div class="metrics-grid">
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $discountsStats['total'] ?></div>
                            <div class="metric-card__label">Всего правил</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $discountsStats['active'] ?></div>
                            <div class="metric-card__label">Активных</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $discountsStats['disabled'] ?></div>
                            <div class="metric-card__label">Выключенных</div>
                        </div>
                    </div>
                </section>

                <section class="panel-card panel-card--lg">
                    <div class="panel-card__header">
                        <div>
                            <h2 class="panel-card__heading">Промокоды</h2>
                            <p class="panel-card__lead">
                                Управление промокодами для корзины, минимальными суммами заказов и сроками действия.
                            </p>
                        </div>
                        <div class="panel-card__header-actions">
                            <a href="promocodes.php" class="btn btn-primary btn-sm">Управление промокодами</a>
                        </div>
                    </div>

                    <div class="metrics-grid">
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $promoStats['total'] ?></div>
                            <div class="metric-card__label">Всего промокодов</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $promoStats['active'] ?></div>
                            <div class="metric-card__label">Активных</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $promoStats['disabled'] ?></div>
                            <div class="metric-card__label">Выключенных</div>
                        </div>
                    </div>
                </section>

                <section class="panel-card panel-card--lg">
                    <div class="panel-card__header">
                        <div>
                            <h2 class="panel-card__heading">Мини-странички главной (Hero-слайды)</h2>
                            <p class="panel-card__lead">
                                Управление слайдером на витрине: объявления акций, стандартный экран, кнопки и фоны (цвет, градиент, 16:9).
                            </p>
                        </div>
                        <div class="panel-card__header-actions">
                            <a href="hero_slides.php" class="btn btn-primary btn-sm">Управление слайдами</a>
                        </div>
                    </div>

                    <div class="metrics-grid">
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $heroStats['total'] ?></div>
                            <div class="metric-card__label">Всего слайдов</div>
                        </div>
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $heroStats['active'] ?></div>
                            <div class="metric-card__label">Активных</div>
                        </div>
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $heroStats['disabled'] ?></div>
                            <div class="metric-card__label">Выключенных</div>
                        </div>
                    </div>
                </section>


                <section class="panel-card panel-card--lg">
                    <div class="panel-card__header">
                        <div>
                            <h2 class="panel-card__heading">Сводка по заказам</h2>
                            <p class="panel-card__lead">
                                Общее количество оформленных заказов и распределение по статусам (`pending`, `paid`, `failed`).
                            </p>
                        </div>
                        <div class="panel-card__header-actions">
                            <a href="orders.php" class="btn btn-primary btn-sm">Управление заказами</a>
                            <a href="my_orders.php" class="btn btn-ghost btn-sm">Мои заказы</a>
                        </div>
                    </div>

                    <div class="metrics-grid">
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $ordersStats['total'] ?></div>
                            <div class="metric-card__label">Всего заказов</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $ordersStats['pending'] ?></div>
                            <div class="metric-card__label">Ожидают (pending)</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $ordersStats['paid'] ?></div>
                            <div class="metric-card__label">Оплачено (paid)</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $ordersStats['failed'] ?></div>
                            <div class="metric-card__label">Отклонено (failed)</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value metric-card__value--sm"><?= number_format($ordersStats['sum'], 2, '.', ' ') ?> ₽</div>
                            <div class="metric-card__label">Оборот без failed</div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($canManageUsers): ?>
                <section class="panel-card panel-card--lg">
                    <div class="panel-card__header">
                        <div>
                            <h2 class="panel-card__heading">Пользователи и роли</h2>
                            <p class="panel-card__lead">
                                Управление учётными записями, назначение ролей (`client`, `manager`, `admin`) и блокировка пользователей.
                            </p>
                        </div>
                        <a href="users.php" class="btn btn-primary btn-sm">Открыть список пользователей</a>
                    </div>

                    <div class="metrics-grid">
                        <div class="metric-card">
                            <div class="metric-card__value"><?= $usersStats['total'] ?></div>
                            <div class="metric-card__label">Всего аккаунтов</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $usersStats['active'] ?></div>
                            <div class="metric-card__label">Активных аккаунтов</div>
                        </div>

                        <div class="metric-card">
                            <div class="metric-card__value"><?= $usersStats['staff'] ?></div>
                            <div class="metric-card__label">Менеджеров и админов</div>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Панель управления</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>
