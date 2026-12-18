<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';

ensure_session();
require_role($pdo, ['manager', 'admin']);

$dpStmt = $pdo->query('SELECT id, title, price FROM products ORDER BY title ASC');
$discountProducts = $dpStmt->fetchAll();

$dcStmt = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC');
$discountCategories = $dcStmt->fetchAll();

$dlStmt = $pdo->query("
    SELECT d.*, p.title AS product_title, c.name AS category_name
    FROM discounts d
    LEFT JOIN products p ON p.id = d.product_id
    LEFT JOIN categories c ON c.id = d.category_id
    ORDER BY d.id DESC
");
$discountsList = $dlStmt->fetchAll();

$oldDiscount = pull_flash_old();
$dScope = (string)($oldDiscount['scope_type'] ?? 'product');
$dProductId = (int)($oldDiscount['product_id'] ?? 0);
$dCategoryId = (int)($oldDiscount['category_id'] ?? 0);
$dType = (string)($oldDiscount['discount_type'] ?? 'percent');
$dValue = (string)($oldDiscount['discount_value'] ?? '');
$dStartsAt = (string)($oldDiscount['starts_at'] ?? '');
$dEndsAt = (string)($oldDiscount['ends_at'] ?? '');
$dActive = isset($oldDiscount['is_active']) ? !empty($oldDiscount['is_active']) : true;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Скидки и акции — Настольный клуб</title>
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
            <div class="back-bar">
                <a href="staff.php" class="btn btn-ghost btn-sm">← Назад в панель управления</a>
            </div>

            <div class="section-head section-head--flush">
                <h1 class="section-title">Скидки и акции</h1>
                <span class="section-count">Правил: <?= count($discountsList) ?></span>
            </div>

            <?= render_flash_alert() ?>

            <section class="panel-card panel-card--lg">
                <div class="panel-card__header">
                    <div>
                        <h2 class="panel-card__heading">Новое правило скидки</h2>
                        <p class="panel-card__lead">
                            Настройка скидки на конкретную игру или категорию с учётом периода действия и активности.
                        </p>
                    </div>
                </div>

                <form method="POST" action="discount_action.php" class="form-card form-card--fluid">
                    <?= csrf_field() ?>

                    <div class="form-stack">
                        <div>
                            <label for="scope_type" class="field-label">Область действия</label>
                            <select id="scope_type" name="scope_type" class="input">
                                <option value="product" <?= $dScope === 'product' ? 'selected' : '' ?>>Конкретная игра</option>
                                <option value="category" <?= $dScope === 'category' ? 'selected' : '' ?>>Категория игр</option>
                            </select>
                        </div>

                        <div>
                            <label for="product_id" class="field-label">Игра (если выбрана игра)</label>
                            <select id="product_id" name="product_id" class="input">
                                <option value="">— Не выбрана —</option>
                                <?php foreach ($discountProducts as $dp): ?>
                                    <option value="<?= (int)$dp['id'] ?>" <?= $dProductId === (int)$dp['id'] ? 'selected' : '' ?>>
                                        <?= e((string)$dp['title']) ?> (<?= number_format((float)$dp['price'], 2, '.', ' ') ?> ₽)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="category_id" class="field-label">Категория (если выбрана категория)</label>
                            <select id="category_id" name="category_id" class="input">
                                <option value="">— Не выбрана —</option>
                                <?php foreach ($discountCategories as $dc): ?>
                                    <option value="<?= (int)$dc['id'] ?>" <?= $dCategoryId === (int)$dc['id'] ? 'selected' : '' ?>>
                                        <?= e((string)$dc['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div>
                            <label for="discount_type" class="field-label">Тип скидки</label>
                            <select id="discount_type" name="discount_type" class="input">
                                <option value="percent" <?= $dType === 'percent' ? 'selected' : '' ?>>Процент (%)</option>
                                <option value="fixed" <?= $dType === 'fixed' ? 'selected' : '' ?>>Фиксированная сумма (₽)</option>
                            </select>
                        </div>

                        <div>
                            <label for="discount_value" class="field-label">Размер скидки</label>
                            <input id="discount_value" type="text" name="discount_value" class="input" placeholder="Например: 15 или 300" value="<?= e($dValue) ?>" required>
                        </div>

                        <div>
                            <label for="starts_at" class="field-label">Начало действия (необязательно)</label>
                            <input id="starts_at" type="datetime-local" name="starts_at" class="input" value="<?= e($dStartsAt) ?>">
                        </div>

                        <div>
                            <label for="ends_at" class="field-label">Окончание действия (необязательно)</label>
                            <input id="ends_at" type="datetime-local" name="ends_at" class="input" value="<?= e($dEndsAt) ?>">
                        </div>

                        <div>
                            <label class="field-label">
                                <input type="checkbox" name="is_active" value="1" <?= $dActive ? 'checked' : '' ?>>
                                Активна
                            </label>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Сохранить скидку</button>
                        </div>
                    </div>
                </form>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Цель</th>
                                <th>Скидка</th>
                                <th>Период</th>
                                <th>Статус</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($discountsList === []): ?>
                                <tr>
                                    <td colspan="6" class="td-empty">Правила скидок пока не добавлены.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($discountsList as $disc): ?>
                                    <?php
                                    $targetLabel = $disc['scope_type'] === 'product'
                                        ? 'Игра: ' . (string)($disc['product_title'] ?? ('#' . (int)$disc['product_id']))
                                        : 'Категория: ' . (string)($disc['category_name'] ?? ('#' . (int)$disc['category_id']));
                                    $valFormatted = $disc['discount_type'] === 'percent'
                                        ? '-' . rtrim(rtrim((string)$disc['discount_value'], '0'), '.') . '%'
                                        : '-' . number_format((float)$disc['discount_value'], 2, '.', ' ') . ' ₽';
                                    $periodText = ($disc['starts_at'] ? date('d.m.Y H:i', strtotime((string)$disc['starts_at'])) : 'сразу')
                                        . ' — '
                                        . ($disc['ends_at'] ? date('d.m.Y H:i', strtotime((string)$disc['ends_at'])) : 'бессрочно');
                                    $isDiscActive = (int)($disc['is_active'] ?? 0) === 1;
                                    ?>
                                    <tr>
                                        <td class="col-nowrap">#<?= (int)$disc['id'] ?></td>
                                        <td><?= e($targetLabel) ?></td>
                                        <td class="col-nowrap"><?= e($valFormatted) ?></td>
                                        <td class="col-nowrap"><?= e($periodText) ?></td>
                                        <td class="col-nowrap"><?= $isDiscActive ? 'Активна' : 'Выключена' ?></td>
                                        <td class="col-nowrap">
                                            <div class="row-actions">
                                                <form method="POST" action="discount_action.php" class="inline-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="discount_id" value="<?= (int)$disc['id'] ?>">
                                                    <button type="submit" name="toggle_discount" class="btn btn-ghost btn-sm">
                                                        <?= $isDiscActive ? 'Выключить' : 'Включить' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" action="discount_action.php" class="inline-form" onsubmit="return confirm('Удалить правило скидки?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="discount_id" value="<?= (int)$disc['id'] ?>">
                                                    <button type="submit" name="delete_discount" class="btn btn-danger btn-sm">Удалить</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Управление скидками</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>
