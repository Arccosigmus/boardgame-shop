<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/image_upload.php';
require_once __DIR__ . '/../source/catalog_service.php';
require_once __DIR__ . '/../source/discount_service.php';

ensure_session();

$filters = [
    'q'               => (string)($_GET['q'] ?? ''),
    'category_id'     => (int)($_GET['category_id'] ?? 0),
    'players'         => (string)($_GET['players'] ?? ''),
    'sort'            => (string)($_GET['sort'] ?? 'new'),
    'only_discounted' => !empty($_GET['only_discounted']) ? 1 : 0,
];

$categories = fetch_categories($pdo);
$games = fetch_catalog_games($pdo, $filters);
$discountsMap = fetch_active_discounts_map($pdo);

$catalogEntries = [];
foreach ($games as $game) {
    $pricing = resolve_product_pricing($game, $discountsMap);
    if ($filters['only_discounted'] === 1 && !$pricing['has_discount']) {
        continue;
    }
    $catalogEntries[] = [
        'game'    => $game,
        'pricing' => $pricing,
    ];
}

$hasActiveFilters = (
    $filters['q'] !== '' ||
    $filters['category_id'] > 0 ||
    $filters['players'] !== '' ||
    $filters['sort'] !== 'new' ||
    $filters['only_discounted'] === 1
);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настольный клуб — магазин настольных игр</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-lounge">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'index'); ?>
        </div>
    </header>

    <main>
        <section class="hero">
            <div class="container">
                <?= render_flash_alert() ?>

                <div class="hero-card">
                    <div>
                        <span class="hero-eyebrow">Вечерний клуб • Каталог игр</span>
                        <h1>Настольные игры для вечеров без суеты</h1>
                        <p>
                            Подборка коробок для уютных партий вдвоём, вдумчивых стратегий и больших компаний.
                            Проверенные остатки, честные характеристики и быстрый подбор под ваш стол.
                        </p>
                        <div class="hero-actions">
                            <a href="#catalog" class="btn btn-primary">Перейти к каталогу</a>
                            <?php if (can_edit_catalog($pdo)): ?>
                                <a href="add.php" class="btn btn-ghost">Пополнить каталог</a>
                            <?php else: ?>
                                <a href="<?= is_logged_in($pdo) ? '#catalog' : 'register.php' ?>" class="btn btn-ghost">
                                    <?= is_logged_in($pdo) ? 'Подобрать игру' : 'Присоединиться к клубу' ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="hero-stats">
                        <div class="stat-box">
                            <div class="stat-value"><?= count($catalogEntries) ?></div>
                            <div class="stat-label">Позиций на витрине</div>
                        </div>
                        <div class="stat-box">
                            <div class="stat-value"><?= count($categories) ?></div>
                            <div class="stat-label">Жанров и категорий</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="catalog" class="catalog-section">
            <div class="container">
                <div class="section-head">
                    <h2 class="section-title">Каталог настольных игр</h2>
                    <span class="section-count">Найдено: <?= count($catalogEntries) ?></span>
                </div>

                <form method="GET" action="index.php#catalog" class="filters-bar">
                    <input
                        type="text"
                        name="q"
                        class="input"
                        placeholder="Поиск по названию или описанию..."
                        value="<?= e($filters['q']) ?>"
                    >

                    <select name="category_id" class="select">
                        <option value="0">Все категории</option>
                        <?php foreach ($categories as $cat): ?>
                            <?php $catId = (int)$cat['id']; ?>
                            <option value="<?= $catId ?>"<?= $catId === $filters['category_id'] ? ' selected' : '' ?>>
                                <?= e((string)$cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="players" class="select">
                        <option value="">Любое число игроков</option>
                        <option value="1-2"<?= $filters['players'] === '1-2' ? ' selected' : '' ?>>На 2 игроков</option>
                        <option value="3-4"<?= $filters['players'] === '3-4' ? ' selected' : '' ?>>Компания 3–4</option>
                        <option value="5+"<?= $filters['players'] === '5+' ? ' selected' : '' ?>>Большая компания 5+</option>
                    </select>

                    <select name="sort" class="select">
                        <option value="new"<?= $filters['sort'] === 'new' ? ' selected' : '' ?>>Сначала новые</option>
                        <option value="price_asc"<?= $filters['sort'] === 'price_asc' ? ' selected' : '' ?>>Сначала дешевле</option>
                        <option value="price_desc"<?= $filters['sort'] === 'price_desc' ? ' selected' : '' ?>>Сначала дороже</option>
                        <option value="title_asc"<?= $filters['sort'] === 'title_asc' ? ' selected' : '' ?>>По алфавиту (А–Я)</option>
                    </select>

                    <label class="filter-check">
                        <input
                            type="checkbox"
                            name="only_discounted"
                            value="1"
                            <?= $filters['only_discounted'] === 1 ? ' checked' : '' ?>
                        >
                        <span>Только со скидкой</span>
                    </label>

                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary btn-sm">Найти</button>
                        <?php if ($hasActiveFilters): ?>
                            <a href="index.php#catalog" class="btn btn-ghost btn-sm">Сброс</a>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if (empty($catalogEntries)): ?>
                    <div class="empty-state">
                        <p>По заданным фильтрам игры не найдены.</p>
                        <div class="empty-state__action">
                            <a href="index.php" class="btn btn-ghost btn-sm">Показать весь каталог</a>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="games-grid">
                        <?php foreach ($catalogEntries as $entry): ?>
                            <?php
                            $game = $entry['game'];
                            $pricing = $entry['pricing'];
                            $imageFile = $game['image_path'] ?? null;
                            $hasImage = is_string($imageFile) && $imageFile !== '';
                            $stock = (int)$game['stock'];
                            $gameUrl = 'product.php?id=' . (int)$game['id'];
                            ?>
                            <article class="game-card">
                                <a href="<?= e($gameUrl) ?>" class="game-cover-wrap">
                                    <?php if ($pricing['has_discount']): ?>
                                        <span class="discount-badge">Скидка <?= e((string)$pricing['badge_text']) ?></span>
                                    <?php endif; ?>

                                    <?php if ($hasImage): ?>
                                        <img
                                            src="<?= e(game_image_url($imageFile, '')) ?>"
                                            alt="<?= e((string)$game['title']) ?>"
                                            class="game-cover"
                                        >
                                    <?php else: ?>
                                        <div class="game-cover-placeholder">Обложка не добавлена</div>
                                    <?php endif; ?>
                                </a>

                                <div class="game-body">
                                    <?php if (!empty($game['category_name'])): ?>
                                        <span class="game-category">
                                            <?= e((string)$game['category_name']) ?>
                                        </span>
                                    <?php endif; ?>

                                    <h3 class="game-title">
                                        <a href="<?= e($gameUrl) ?>" class="game-title-link">
                                            <?= e((string)$game['title']) ?>
                                        </a>
                                    </h3>

                                    <?php if (!empty($game['description'])): ?>
                                        <p class="game-desc">
                                            <?= e((string)$game['description']) ?>
                                        </p>
                                    <?php endif; ?>

                                    <div class="game-meta">
                                        <span class="meta-pill">
                                            <?= (int)$game['min_players'] ?>–<?= (int)$game['max_players'] ?> игроков
                                        </span>
                                        <span class="meta-pill">
                                            ~<?= (int)$game['play_time_min'] ?> мин
                                        </span>
                                    </div>

                                    <div class="game-footer">
                                        <div>
                                            <?php if ($pricing['has_discount']): ?>
                                                <div class="price-old">
                                                    <?= number_format((float)$pricing['base_price'], 2, '.', ' ') ?> ₽
                                                </div>
                                                <div class="game-price game-price--discounted">
                                                    <?= number_format((float)$pricing['final_price'], 2, '.', ' ') ?> ₽
                                                    <span class="discount-tag"><?= e((string)$pricing['badge_text']) ?></span>
                                                </div>
                                            <?php else: ?>
                                                <div class="game-price">
                                                    <?= number_format((float)$pricing['base_price'], 2, '.', ' ') ?> ₽
                                                </div>
                                            <?php endif; ?>

                                            <div class="game-stock">
                                                <?= $stock > 0 ? ('В наличии: ' . $stock . ' шт.') : 'Нет в наличии' ?>
                                            </div>
                                        </div>

                                        <div class="game-card-actions">
                                            <a href="<?= e($gameUrl) ?>" class="btn btn-ghost btn-sm">
                                                Подробнее
                                            </a>
                                            <?php render_game_card_actions($pdo, $game); ?>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Учебный веб-проект на PHP & MariaDB</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>