<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/image_upload.php';
require_once __DIR__ . '/../source/cart_service.php';
require_once __DIR__ . '/../source/order_service.php';

ensure_session();

$user = current_user($pdo);
$cart = cart_items_raw();
$activePromo = cart_get_promo_code();

$completedOrderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT) ?: 0;
$completedOrder = null;
$completedItems = [];

if ($completedOrderId > 0) {
    $oStmt = $pdo->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
    $oStmt->execute([':id' => $completedOrderId]);
    $completedOrder = $oStmt->fetch() ?: null;

    if ($completedOrder !== null) {
        $grouped = fetch_order_items_grouped($pdo, [(int)$completedOrder['id']]);
        $completedItems = $grouped[(int)$completedOrder['id']] ?? [];
    }
}

if ($completedOrder === null && $cart === []) {
    set_flash_message('error', 'Корзина пуста. Добавьте игру перед оформлением заказа.');
    redirect_to('cart.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify($_POST['csrf_token'] ?? null);

    if ($cart === []) {
        set_flash_message('error', 'Корзина пуста.');
        redirect_to('cart.php');
    }

    $customerName = trim((string)($_POST['customer_name'] ?? ''));
    $customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
    $customerEmail = trim((string)($_POST['customer_email'] ?? ''));

    $oldInput = [
        'customer_name'  => $customerName,
        'customer_phone' => $customerPhone,
        'customer_email' => $customerEmail,
    ];

    $digitsOnlyPhone = preg_replace('/\D+/', '', $customerPhone) ?? '';

    if (mb_strlen($customerName) < 2) {
        set_flash_message('error', 'Укажите имя получателя (минимум 2 символа).', $oldInput);
        redirect_to('checkout.php');
    }
    if (!preg_match('/^[0-9+\-\s()]+$/', $customerPhone) || strlen($digitsOnlyPhone) < 7) {
        set_flash_message('error', 'Укажите корректный номер телефона (только цифры и символы + - ( ) пробел, минимум 7 цифр).', $oldInput);
        redirect_to('checkout.php');
    }
    if ($customerEmail === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        set_flash_message('error', 'Укажите корректный e-mail.', $oldInput);
        redirect_to('checkout.php');
    }

    $created = create_order_from_cart(
        $pdo,
        $user !== null ? (int)$user['id'] : null,
        $customerName,
        $customerPhone,
        $customerEmail,
        $cart,
        $activePromo
    );

    if (!$created['ok']) {
        set_flash_message('error', (string)($created['error'] ?? 'Не удалось оформить заказ.'), $oldInput);
        redirect_to('checkout.php');
    }

    $newOrderId = (int)$created['order_id'];
    cart_clear();

    set_flash_message('success', 'Заказ #' . $newOrderId . ' создан (статус: pending).');
    redirect_to('checkout.php?order_id=' . $newOrderId);
}

$tgBotLink = '';
if ($completedOrder !== null) {
    $token = trim((string)($completedOrder['public_token'] ?? ''));
    if ($token === '') {
        $token = bin2hex(random_bytes(16));
        $updTok = $pdo->prepare('UPDATE orders SET public_token = :tok WHERE id = :id');
        $updTok->execute([':tok' => $token, ':id' => (int)$completedOrder['id']]);
        $completedOrder['public_token'] = $token;
    }

    $botUsernameRaw = (string)($_ENV['BOT_USERNAME'] ?? getenv('BOT_USERNAME') ?? '');
    $botUsername = ltrim(trim($botUsernameRaw), '@');
    if ($botUsername !== '') {
        $tgBotLink = 'https://t.me/' . rawurlencode($botUsername) . '?start=tok_' . rawurlencode($token);
    }
}

$cartData = cart_get_details($pdo, $activePromo);
$totals = $cartData['totals'];
$old = pull_flash_old();
$valName = (string)($old['customer_name'] ?? ($user['username'] ?? ''));
$valPhone = (string)($old['customer_phone'] ?? '');
$valEmail = (string)($old['customer_email'] ?? ($user['email'] ?? ''));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оформление заказа — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-lounge">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'cart'); ?>
        </div>
    </header>

    <main class="catalog-section page-main">
        <div class="container">
            <div class="back-bar">
                <a href="<?= $completedOrder !== null ? 'index.php#catalog' : 'cart.php' ?>" class="btn btn-ghost btn-sm">
                    ← <?= $completedOrder !== null ? 'В каталог' : 'Назад в корзину' ?>
                </a>
            </div>

            <?= render_flash_alert() ?>

            <?php if ($completedOrder !== null): ?>
                <section class="panel-card panel-card--md">
                    <h1 class="section-title section-title--mb-sm">Заказ #<?= (int)$completedOrder['id'] ?> оформлен</h1>
                    <p class="order-done__meta">
                        Покупатель: <strong><?= e((string)$completedOrder['customer_name']) ?></strong> •
                        Телефон: <strong><?= e((string)($completedOrder['customer_phone'] ?? '—')) ?></strong> •
                        E-mail: <strong><?= e((string)$completedOrder['customer_email']) ?></strong> •
                        Статус: <strong><?= e((string)$completedOrder['status']) ?></strong>
                    </p>

                    <?php if ($completedItems !== []): ?>
                        <div class="order-items-box">
                            <div class="order-items-box__title">Состав заказа:</div>
                            <ul class="order-items-list">
                                <?php foreach ($completedItems as $cItem): ?>
                                    <li>
                                        <?= e((string)$cItem['product_title']) ?> —
                                        <?= (int)$cItem['qty'] ?> шт. × <?= number_format((float)$cItem['price'], 2, '.', ' ') ?> ₽
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="order-done__sum">
                        Сумма: <?= number_format((float)$completedOrder['total_amount'], 2, '.', ' ') ?> ₽
                    </div>

                    <div class="order-done__actions">
                        <?php if ($tgBotLink !== ''): ?>
                            <a href="<?= e($tgBotLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                                Открыть заказ в Telegram
                            </a>
                        <?php endif; ?>
                        <a href="index.php#catalog" class="btn <?= $tgBotLink !== '' ? 'btn-ghost' : 'btn-primary' ?>">
                            Вернуться в каталог
                        </a>
                        <?php if ($user !== null): ?>
                            <a href="my_orders.php" class="btn btn-ghost">Мои заказы</a>
                        <?php endif; ?>
                        <?php if (can_edit_catalog($pdo)): ?>
                            <a href="orders.php" class="btn btn-ghost">Управление заказами</a>
                        <?php endif; ?>
                    </div>
                </section>
            <?php else: ?>
                <div class="section-head">
                    <h1 class="section-title">Оформление заказа</h1>
                    <span class="section-count">Позиций: <?= (int)$cartData['total_qty'] ?> шт.</span>
                </div>

                <div class="checkout-grid">
                    <form method="POST" action="checkout.php" class="form-card form-card--fluid">
                        <?= csrf_field() ?>

                        <div class="form-stack">
                            <div>
                                <label for="customer_name" class="field-label">Имя получателя</label>
                                <input id="customer_name" type="text" name="customer_name" class="input" value="<?= e($valName) ?>" required>
                            </div>

                            <div>
                                <label for="customer_phone" class="field-label">Телефон</label>
                                <input id="customer_phone" type="text" name="customer_phone" class="input" placeholder="+7 (999) 000-00-00" value="<?= e($valPhone) ?>" required>
                            </div>

                            <div>
                                <label for="customer_email" class="field-label">E-mail</label>
                                <input id="customer_email" type="email" name="customer_email" class="input" value="<?= e($valEmail) ?>" required>
                            </div>

                            <div class="form-actions">
                                <a href="cart.php" class="btn btn-ghost">В корзину</a>
                                <button type="submit" class="btn btn-primary">Подтвердить заказ</button>
                            </div>
                        </div>
                    </form>

                    <div class="panel-card">
                        <h2 class="panel-card__title">Состав заказа</h2>
                        <div class="checkout-items">
                            <?php foreach ($cartData['items'] as $pItem): ?>
                                <?php $thumb = game_image_url($pItem['image_path'], ''); ?>
                                <div class="checkout-item">
                                    <div class="checkout-item__info">
                                        <?php if ($thumb !== ''): ?>
                                            <img src="<?= e($thumb) ?>" alt="<?= e((string)$pItem['title']) ?>" class="checkout-item__thumb">
                                        <?php endif; ?>
                                        <div>
                                            <div class="checkout-item__title"><?= e((string)$pItem['title']) ?></div>
                                            <div class="checkout-item__meta">
                                                <?= (int)$pItem['qty'] ?> шт. × <?= number_format((float)$pItem['price'], 2, '.', ' ') ?> ₽
                                                <?php if (!empty($pItem['has_discount'])): ?>
                                                    (скидка <?= e((string)$pItem['badge_text']) ?>)
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="checkout-item__sum">
                                        <?= number_format((float)$pItem['line_total'], 2, '.', ' ') ?> ₽
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="cart-summary__row">
                            <span>Позиции со скидками</span>
                            <span><?= number_format((float)$cartData['items_subtotal'], 2, '.', ' ') ?> ₽</span>
                        </div>

                        <?php if ((float)$totals['threshold_discount'] > 0): ?>
                            <div class="cart-summary__row">
                                <span>Скидка от суммы заказа (5%)</span>
                                <span>−<?= number_format((float)$totals['threshold_discount'], 2, '.', ' ') ?> ₽</span>
                            </div>
                        <?php endif; ?>

                        <?php if ((float)$totals['promo_discount'] > 0 && !empty($totals['applied_promo'])): ?>
                            <div class="cart-summary__row">
                                <span>Промокод <?= e((string)$totals['applied_promo']) ?></span>
                                <span>−<?= number_format((float)$totals['promo_discount'], 2, '.', ' ') ?> ₽</span>
                            </div>
                        <?php endif; ?>

                        <div class="checkout-total">
                            <span>Итого к оплате:</span>
                            <span class="game-price game-price--summary"><?= number_format((float)$cartData['total_sum'], 2, '.', ' ') ?> ₽</span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Оформление заказа</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>