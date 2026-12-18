<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/image_upload.php';
require_once __DIR__ . '/../source/discount_service.php';

ensure_session();

$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if ($productId <= 0) {
    set_flash_message('error', 'Некорректный идентификатор игры.');
    redirect_to('index.php#catalog');
}

$canManage = can_edit_catalog($pdo);

$sql = "
    SELECT p.id, p.category_id, p.title, p.description, p.price, p.image_path,
           p.stock, p.min_players, p.max_players, p.play_time_min, p.is_active,
           c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.id = :id
    LIMIT 1
";
$stmt = $pdo->prepare($sql);
$stmt->execute([':id' => $productId]);
$product = $stmt->fetch();

if (!$product || ((int)($product['is_active'] ?? 1) !== 1 && !$canManage)) {
    set_flash_message('error', 'Игра не найдена или снята с витрины.');
    redirect_to('index.php#catalog');
}

$discountsMap = fetch_active_discounts_map($pdo);
$productPricing = resolve_product_pricing($product, $discountsMap);

$relatedSql = "
    SELECT p.id, p.category_id, p.title, p.price, p.image_path, p.stock,
           p.min_players, p.max_players, p.play_time_min,
           c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE p.id != :id
      AND p.is_active = 1
    ORDER BY
        (p.category_id = :category_id) DESC,
        (p.stock > 0) DESC,
        ABS(CAST(p.min_players AS SIGNED) - :min_players) ASC,
        p.id DESC
    LIMIT 4
";
$relatedStmt = $pdo->prepare($relatedSql);
$relatedStmt->execute([
    ':id'          => (int)$product['id'],
    ':category_id' => (int)($product['category_id'] ?? 0),
    ':min_players' => (int)($product['min_players'] ?? 2),
]);
$relatedGames = $relatedStmt->fetchAll();

$imgUrl = game_image_url($product['image_path'] ?? null, '');
$stock = (int)($product['stock'] ?? 0);
$isActiveProduct = ((int)($product['is_active'] ?? 1)) === 1;
$inStock = $stock > 0 && $isActiveProduct;
$returnUrl = 'product.php?id=' . (int)$product['id'];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e((string)$product['title']) ?> — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-lounge">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'product'); ?>
        </div>
    </header>

    <main class="catalog-section page-main">
        <div class="container">
            <div class="product-topbar">
                <a href="index.php#catalog" class="btn btn-ghost btn-sm">← Назад в каталог</a>

                <div class="product-topbar__actions">
                    <?php if ($canManage): ?>
                        <a href="edit.php?id=<?= (int)$product['id'] ?>" class="btn btn-ghost btn-sm">Редактировать карточку</a>
                        <a href="manage.php" class="btn btn-ghost btn-sm">В таблицу</a>
                    <?php endif; ?>
                </div>
            </div>

            <?= render_flash_alert() ?>

            <section class="product-detail">
                <div>
                    <?php if ($imgUrl !== ''): ?>
                        <img
                            src="<?= e($imgUrl) ?>"
                            alt="<?= e((string)$product['title']) ?>"
                            class="product-detail__img"
                        >
                    <?php else: ?>
                        <div class="product-detail__placeholder">
                            Обложка не загружена
                        </div>
                    <?php endif; ?>
                </div>

                <div class="product-detail__body">
                    <div class="product-detail__badges">
                        <?php if (!empty($product['category_name'])): ?>
                            <span class="game-category"><?= e((string)$product['category_name']) ?></span>
                        <?php endif; ?>
                        <?php if ($productPricing['has_discount']): ?>
                            <span class="discount-badge discount-badge--inline">
                                Скидка <?= e((string)$productPricing['badge_text']) ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!$isActiveProduct): ?>
                            <span class="product-detail__hidden">Скрыта с витрины</span>
                        <?php endif; ?>
                    </div>

                    <h1 class="section-title section-title--reset"><?= e((string)$product['title']) ?></h1>

                    <div class="product-detail__specs">
                        <span class="meta-pill">Игроки: <strong><?= (int)$product['min_players'] ?>–<?= (int)$product['max_players'] ?></strong></span>
                        <span class="meta-pill">Партия: <strong>~<?= (int)$product['play_time_min'] ?> мин</strong></span>
                        <span class="meta-pill">Наличие: <strong><?= $inStock ? $stock . ' шт.' : 'Нет в наличии' ?></strong></span>
                    </div>

                    <?php if ($productPricing['has_discount']): ?>
                        <div class="product-pricing-box">
                            <div class="price-old">
                                <?= number_format((float)$productPricing['base_price'], 2, '.', ' ') ?> ₽
                            </div>
                            <div class="product-detail__price game-price--discounted">
                                <?= number_format((float)$productPricing['final_price'], 2, '.', ' ') ?> ₽
                                <span class="discount-tag"><?= e((string)$productPricing['badge_text']) ?></span>
                            </div>
                            <div class="discount-meta">
                                Экономия <?= number_format((float)$productPricing['saved_amount'], 2, '.', ' ') ?> ₽
                                <?php if (!empty($productPricing['ends_at_formatted'])): ?>
                                    • Действует до <?= e((string)$productPricing['ends_at_formatted']) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="product-detail__price">
                            <?= number_format((float)$productPricing['base_price'], 2, '.', ' ') ?> ₽
                        </div>
                    <?php endif; ?>

                    <p class="product-detail__desc">
                        <?= nl2br(e((string)($product['description'] ?? 'Подробное описание игры скоро появится.'))) ?>
                    </p>

                    <div class="product-detail__actions">
                        <?php if ($inStock): ?>
                            <form method="POST" action="cart_action.php" class="product-add-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                                <input type="hidden" name="redirect" value="<?= e($returnUrl) ?>">
                                <input
                                    type="number"
                                    name="qty"
                                    value="1"
                                    min="1"
                                    max="<?= $stock ?>"
                                    class="input input--qty"
                                    aria-label="Количество"
                                >
                                <button type="submit" name="add" class="btn btn-primary">Добавить в корзину</button>
                            </form>
                        <?php else: ?>
                            <button type="button" class="btn btn-ghost" disabled>Нет в наличии</button>
                        <?php endif; ?>

                        <a href="cart.php" class="btn btn-ghost">Перейти в корзину</a>
                    </div>
                </div>
            </section>

            <?php if ($relatedGames !== []): ?>
                <section class="related-section">
                    <div class="section-head">
                        <h2 class="section-title section-title--lg">Похожие игры</h2>
                        <span class="section-count">Рекомендации каталога</span>
                    </div>

                    <div class="games-grid">
                        <?php foreach ($relatedGames as $rel): ?>
                            <?php
                            $relPricing = resolve_product_pricing($rel, $discountsMap);
                            $relImg = game_image_url($rel['image_path'] ?? null, '');
                            $relInStock = ((int)$rel['stock']) > 0;
                            $relUrl = 'product.php?id=' . (int)$rel['id'];
                            ?>
                            <article class="game-card">
                                <a href="<?= e($relUrl) ?>" class="game-cover-wrap">
                                    <?php if ($relPricing['has_discount']): ?>
                                        <span class="discount-badge">Скидка <?= e((string)$relPricing['badge_text']) ?></span>
                                    <?php endif; ?>

                                    <?php if ($relImg !== ''): ?>
                                        <img
                                            src="<?= e($relImg) ?>"
                                            alt="<?= e((string)$rel['title']) ?>"
                                            class="game-cover"
                                        >
                                    <?php else: ?>
                                        <div class="game-cover-placeholder">Обложка не добавлена</div>
                                    <?php endif; ?>
                                </a>

                                <div class="game-body">
                                    <?php if (!empty($rel['category_name'])): ?>
                                        <span class="game-category"><?= e((string)$rel['category_name']) ?></span>
                                    <?php endif; ?>

                                    <h3 class="game-title">
                                        <a href="<?= e($relUrl) ?>" class="game-title-link">
                                            <?= e((string)$rel['title']) ?>
                                        </a>
                                    </h3>

                                    <div class="game-meta">
                                        <span class="meta-pill">
                                            <?= (int)$rel['min_players'] ?>–<?= (int)$rel['max_players'] ?> игроков
                                        </span>
                                        <span class="meta-pill">
                                            ~<?= (int)$rel['play_time_min'] ?> мин
                                        </span>
                                    </div>

                                    <div class="game-footer">
                                        <div>
                                            <?php if ($relPricing['has_discount']): ?>
                                                <div class="price-old">
                                                    <?= number_format((float)$relPricing['base_price'], 2, '.', ' ') ?> ₽
                                                </div>
                                                <div class="game-price game-price--discounted">
                                                    <?= number_format((float)$relPricing['final_price'], 2, '.', ' ') ?> ₽
                                                    <span class="discount-tag"><?= e((string)$relPricing['badge_text']) ?></span>
                                                </div>
                                            <?php else: ?>
                                                <div class="game-price">
                                                    <?= number_format((float)$relPricing['base_price'], 2, '.', ' ') ?> ₽
                                                </div>
                                            <?php endif; ?>

                                            <div class="game-stock">
                                                <?= $relInStock ? 'В наличии: ' . (int)$rel['stock'] . ' шт.' : 'Нет в наличии' ?>
                                            </div>
                                        </div>

                                        <a href="<?= e($relUrl) ?>" class="btn btn-ghost btn-sm">Подробнее</a>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Карточка игры</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>
