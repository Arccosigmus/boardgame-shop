<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/image_upload.php';

ensure_session();
require_role($pdo, ['manager', 'admin']);

$searchQuery = trim((string)($_GET['q'] ?? ''));
$categoryId = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT) ?: 0;
$stockFilter = (string)($_GET['stock'] ?? 'all');

$allowedStockFilters = ['all', 'in_stock', 'low_stock', 'out_of_stock', 'inactive'];
if (!in_array($stockFilter, $allowedStockFilters, true)) {
    $stockFilter = 'all';
}

$categories = [];
try {
    $catStmt = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC');
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {
    $categories = [];
}

$where = [];
$params = [];

if ($searchQuery !== '') {
    $where[] = '(p.title LIKE :q OR p.description LIKE :q)';
    $params[':q'] = '%' . $searchQuery . '%';
}

if ($categoryId > 0) {
    $where[] = 'p.category_id = :category_id';
    $params[':category_id'] = $categoryId;
}

switch ($stockFilter) {
    case 'in_stock':
        $where[] = 'p.stock > 0 AND p.is_active = 1';
        break;
    case 'low_stock':
        $where[] = 'p.stock > 0 AND p.stock <= 3 AND p.is_active = 1';
        break;
    case 'out_of_stock':
        $where[] = 'p.stock <= 0';
        break;
    case 'inactive':
        $where[] = 'p.is_active = 0';
        break;
}

$sql = "
    SELECT p.id, p.title, p.description, p.price, p.image_path, p.stock,
           p.min_players, p.max_players, p.play_time_min, p.is_active,
           c.name AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
";

if ($where !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}

$sql .= ' ORDER BY p.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление каталогом — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-industrial">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'manage'); ?>
        </div>
    </header>

    <main class="catalog-section page-main">
        <div class="container">
            <div class="section-head">
                <h1 class="section-title">Управление каталогом игр</h1>
                <span class="section-count">Найдено записей: <?= count($products) ?></span>
            </div>

            <?= render_flash_alert() ?>

            <form method="GET" action="manage.php" class="manage-filters">
                <input
                    type="text"
                    name="q"
                    class="input manage-search"
                    placeholder="Поиск по названию или описанию..."
                    value="<?= e($searchQuery) ?>"
                >

                <select name="category_id" class="input manage-cat">
                    <option value="0">Все категории</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= $categoryId === (int)$cat['id'] ? 'selected' : '' ?>>
                            <?= e((string)$cat['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="stock" class="input manage-stock">
                    <option value="all" <?= $stockFilter === 'all' ? 'selected' : '' ?>>Все остатки и статусы</option>
                    <option value="in_stock" <?= $stockFilter === 'in_stock' ? 'selected' : '' ?>>В наличии (активные)</option>
                    <option value="low_stock" <?= $stockFilter === 'low_stock' ? 'selected' : '' ?>>Мало штук (≤ 3)</option>
                    <option value="out_of_stock" <?= $stockFilter === 'out_of_stock' ? 'selected' : '' ?>>Нет в наличии (0)</option>
                    <option value="inactive" <?= $stockFilter === 'inactive' ? 'selected' : '' ?>>Скрытые / неактивные</option>
                </select>

                <button type="submit" class="btn btn-primary btn-sm">Применить</button>
                <a href="manage.php" class="btn btn-ghost btn-sm">Сбросить</a>
            </form>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Обложка</th>
                            <th>Название и категория</th>
                            <th>Параметры</th>
                            <th>Запас</th>
                            <th class="th-right">Цена</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                            <tr>
                                <td colspan="7" class="td-empty">
                                    По заданным фильтрам игры не найдены.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $row): ?>
                                <?php
                                $imgSrc = game_image_url($row['image_path'] ?? null, '');
                                $isActiveRow = ((int)($row['is_active'] ?? 1)) === 1;
                                ?>
                                <tr class="<?= !$isActiveRow ? 'tr-inactive' : '' ?>">
                                    <td class="col-nowrap">#<?= (int)$row['id'] ?></td>
                                    <td class="col-nowrap">
                                        <?php if ($imgSrc !== ''): ?>
                                            <img
                                                src="<?= e($imgSrc) ?>"
                                                alt="<?= e((string)$row['title']) ?>"
                                                class="manage-thumb"
                                            >
                                        <?php else: ?>
                                            <span class="no-photo-label">Нет фото</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="row-title">
                                            <a href="product.php?id=<?= (int)$row['id'] ?>" class="game-title-link">
                                                <?= e((string)$row['title']) ?>
                                            </a>
                                            <?php if (!$isActiveRow): ?>
                                                <span class="row-hidden-badge">(скрыта)</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($row['category_name'])): ?>
                                            <div class="row-subtitle">
                                                <?= e((string)$row['category_name']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="col-nowrap col-params">
                                        <?= (int)$row['min_players'] ?>–<?= (int)$row['max_players'] ?> игр. • ~<?= (int)$row['play_time_min'] ?> мин
                                    </td>
                                    <td class="col-nowrap"><?= (int)$row['stock'] ?> шт.</td>
                                    <td class="col-price">
                                        <?= number_format((float)$row['price'], 2, '.', ' ') ?> ₽
                                    </td>
                                    <td class="col-nowrap">
                                        <div class="row-actions">
                                            <a href="edit.php?id=<?= (int)$row['id'] ?>" class="btn btn-ghost btn-sm">Изменить</a>

                                            <form method="POST" action="action.php" class="inline-form">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" name="toggle_active" class="btn btn-ghost btn-sm">
                                                    <?= $isActiveRow ? 'Скрыть' : 'Показать' ?>
                                                </button>
                                            </form>

                                            <form method="POST" action="action.php" class="inline-form" onsubmit="return confirm('Удалить игру?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" name="delete" class="btn btn-danger btn-sm">Удалить</button>
                                            </form>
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
            <span>Настольный клуб • Таблица управления</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>
