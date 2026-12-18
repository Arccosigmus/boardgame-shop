<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/image_upload.php';
require_once __DIR__ . '/../source/cart_service.php';

ensure_session();

$cartData = cart_get_details($pdo);
if ($cartData['adjusted']) {
    set_flash_message('error', 'Часть позиций в корзине скорректирована с учётом актуальных остатков на складе.');
}

$totals = $cartData['totals'];
$savedPromoCode = cart_get_promo_code() ?? '';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Корзина — Настольный клуб</title>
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
            <div class="section-head">
                <h1 class="section-title">Корзина</h1>
                <span class="section-count">Товаров: <?= (int) $cartData['total_qty'] ?> шт.</span>
            </div>

            <?= render_flash_alert() ?>

            <?php if (empty($cartData['items'])): ?>
                <div class="empty-state">
                    <p>В вашей корзине пока пусто.</p>
                    <div class="empty-state__action">
                        <a href="index.php#catalog" class="btn btn-primary btn-sm">Перейти к каталогу</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="cart-layout">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Игра</th>
                                    <th>Цена</th>
                                    <th>Количество</th>
                                    <th class="th-right">Сумма</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($cartData['items'] as $item): ?>
                                    <?php
                                    $imageFile = $item['image_path'] ?? null;
                                    $hasImage = is_string($imageFile) && $imageFile !== '';
                                    $hasDiscount = !empty($item['has_discount']);
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="cart-item-cell">
                                                <?php if ($hasImage): ?>
                                                    <img
                                                        src="<?= e(game_image_url($imageFile, '')) ?>"
                                                        alt="<?= e((string) $item['title']) ?>"
                                                        class="cart-thumb"
                                                    >
                                                <?php endif; ?>
                                                <div>
                                                    <div class="row-title">
                                                        <?= e((string) $item['title']) ?>
                                                        <?php if ($hasDiscount): ?>
                                                            <span class="discount-tag"><?= e((string) $item['badge_text']) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="row-stock">
                                                        На складе: <?= (int) $item['stock'] ?> шт.
                                                    </div>
                                                </div>
                                            </div>
                                        </td>

                                        <td class="col-nowrap col-tabular">
                                            <?php if ($hasDiscount): ?>
                                                <div class="price-old">
                                                    <?= number_format((float) $item['base_price'], 2, '.', ' ') ?> ₽
                                                </div>
                                            <?php endif; ?>
                                            <div><?= number_format((float) $item['price'], 2, '.', ' ') ?> ₽</div>
                                        </td>

                                        <td class="col-nowrap">
                                            <form method="POST" action="cart_action.php" class="qty-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                                <input
                                                    type="number"
                                                    name="qty"
                                                    class="input input--cart-qty"
                                                    min="0"
                                                    max="<?= (int) $item['stock'] ?>"
                                                    value="<?= (int) $item['qty'] ?>"
                                                >
                                                <button type="submit" name="set_qty" class="btn btn-ghost btn-sm">ОК</button>
                                            </form>
                                        </td>

                                        <td class="col-price">
                                            <?= number_format((float) $item['line_total'], 2, '.', ' ') ?> ₽
                                        </td>

                                        <td class="col-nowrap td-right">
                                            <form method="POST" action="cart_action.php">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="product_id" value="<?= (int) $item['id'] ?>">
                                                <button type="submit" name="remove" class="btn btn-danger btn-sm">×</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <aside class="cart-summary">
                        <h2 class="cart-summary__title">Итого к заказу</h2>

                        <div class="cart-summary__row">
                            <span>Количество коробок</span>
                            <span><?= (int) $cartData['total_qty'] ?> шт.</span>
                        </div>

                        <div class="cart-summary__row">
                            <span>Товары (с учётом скидок игр)</span>
                            <span><?= number_format((float) $cartData['items_subtotal'], 2, '.', ' ') ?> ₽</span>
                        </div>

                        <?php if ((float) $totals['threshold_discount'] > 0): ?>
                            <div class="cart-summary__row">
                                <span>Скидка от суммы заказа (5%)</span>
                                <span>−<?= number_format((float) $totals['threshold_discount'], 2, '.', ' ') ?> ₽</span>
                            </div>
                        <?php endif; ?>

                        <?php if ((float) $totals['promo_discount'] > 0 && !empty($totals['applied_promo'])): ?>
                            <div class="cart-summary__row">
                                <span>Промокод <?= e((string) $totals['applied_promo']) ?></span>
                                <span>−<?= number_format((float) $totals['promo_discount'], 2, '.', ' ') ?> ₽</span>
                            </div>
                        <?php endif; ?>

                        <div class="discount-meta">
                            <?= e((string) $totals['threshold_hint']) ?>
                        </div>
                        <?php if (!empty($totals['promo_message'])): ?>
                            <div class="discount-meta">
                                <?= e((string) $totals['promo_message']) ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="cart_action.php" class="cart-summary__clear">
                            <?= csrf_field() ?>
                            <input type="hidden" name="redirect" value="cart.php">
                            <label for="promo_code" class="field-label">Промокод (например: CLUB10, BOARD500)</label>
                            <div class="qty-form">
                                <input
                                    id="promo_code"
                                    type="text"
                                    name="promo_code"
                                    class="input"
                                    placeholder="Введите промокод"
                                    value="<?= e($savedPromoCode) ?>"
                                >
                                <button type="submit" name="apply_promo" class="btn btn-ghost btn-sm">Применить</button>
                                <?php if ($savedPromoCode !== ''): ?>
                                    <button type="submit" name="clear_promo" class="btn btn-ghost btn-sm">×</button>
                                <?php endif; ?>
                            </div>
                        </form>

                        <div class="cart-summary__total">
                            <span class="cart-summary__label">К оплате</span>
                            <span class="game-price game-price--summary">
                                <?= number_format((float) $cartData['total_sum'], 2, '.', ' ') ?> ₽
                            </span>
                        </div>

                        <a href="checkout.php" class="btn btn-primary cart-summary__checkout">Перейти к оформлению</a>

                        <form method="POST" action="cart_action.php" class="cart-summary__clear">
                            <?= csrf_field() ?>
                            <button type="submit" name="clear" class="btn btn-ghost btn-sm btn--full">Очистить корзину</button>
                        </form>
                    </aside>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Корзина</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>