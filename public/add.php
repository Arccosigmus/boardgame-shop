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

$old = pull_flash_old();
$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();

$oldCategoryId  = isset($old['category_id']) ? (int)$old['category_id'] : 0;
$oldTitle       = (string)($old['title'] ?? '');
$oldDescription = (string)($old['description'] ?? '');
$oldPrice       = (string)($old['price'] ?? '');
$oldStock       = isset($old['stock']) ? (int)$old['stock'] : 0;
$oldMinPlayers  = isset($old['min_players']) ? (int)$old['min_players'] : 1;
$oldMaxPlayers  = isset($old['max_players']) ? (int)$old['max_players'] : 2;
$oldPlayTime    = isset($old['play_time_min']) ? (int)$old['play_time_min'] : 30;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Добавление игры — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-industrial">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'add'); ?>
        </div>
    </header>

    <main class="form-page-wrapper">
        <div class="form-card">
            <h1>Добавление игры</h1>
            <?= render_flash_alert() ?>

            <form method="POST" action="action.php" enctype="multipart/form-data" class="form-stack">
                <?= csrf_field() ?>

                <div>
                    <label for="category_id" class="field-label">Категория</label>
                    <select id="category_id" name="category_id" class="select" required>
                        <option value="" disabled<?= $oldCategoryId <= 0 ? ' selected' : '' ?>>Выберите категорию</option>
                        <?php foreach ($categories as $cat): ?>
                            <?php $catId = (int)$cat['id']; ?>
                            <?php $selected = ($catId === $oldCategoryId) ? ' selected' : ''; ?>
                            <option value="<?= $catId ?>"<?= $selected ?>>
                                <?= htmlspecialchars((string)$cat['name'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label for="title" class="field-label">Название игры</label>
                    <input
                        id="title"
                        type="text"
                        name="title"
                        class="input"
                        placeholder="Например, Маракайбо"
                        value="<?= htmlspecialchars($oldTitle, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                </div>

                <div>
                    <label for="description" class="field-label">Описание</label>
                    <textarea
                        id="description"
                        name="description"
                        class="textarea"
                        placeholder="Кратко опишите правила, атмосферу и особенности партии..."
                        required
                    ><?= htmlspecialchars($oldDescription, ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <div class="form-row-2">
                    <div>
                        <label for="price" class="field-label">Цена (₽)</label>
                        <input
                            id="price"
                            type="number"
                            step="0.01"
                            min="0"
                            name="price"
                            class="input"
                            placeholder="2490.00"
                            value="<?= htmlspecialchars($oldPrice, ENT_QUOTES, 'UTF-8') ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="stock" class="field-label">В запасе (шт.)</label>
                        <input
                            id="stock"
                            type="number"
                            min="0"
                            name="stock"
                            class="input"
                            value="<?= $oldStock ?>"
                            required
                        >
                    </div>
                </div>

                <div class="form-row-2">
                    <div>
                        <label for="min_players" class="field-label">Мин. игроков</label>
                        <input
                            id="min_players"
                            type="number"
                            min="1"
                            name="min_players"
                            class="input"
                            value="<?= $oldMinPlayers ?>"
                            required
                        >
                    </div>

                    <div>
                        <label for="max_players" class="field-label">Макс. игроков</label>
                        <input
                            id="max_players"
                            type="number"
                            min="1"
                            name="max_players"
                            class="input"
                            value="<?= $oldMaxPlayers ?>"
                            required
                        >
                    </div>
                </div>

                <div>
                    <label for="play_time_min" class="field-label">Время партии (мин)</label>
                    <input
                        id="play_time_min"
                        type="number"
                        min="1"
                        name="play_time_min"
                        class="input"
                        value="<?= $oldPlayTime ?>"
                        required
                    >
                </div>

                <div>
                    <label for="image" class="field-label">
                        Обложка игры (один файл JPG, PNG, WEBP до 5 МБ)
                    </label>
                    <div class="file-input-row">
                        <input
                            id="image"
                            type="file"
                            name="image"
                            class="input"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >
                        <button
                            type="button"
                            class="btn btn-ghost btn-sm"
                            onclick="document.getElementById('image').value = '';"
                        >
                            Очистить
                        </button>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="manage.php" class="btn btn-ghost">Отмена</a>
                    <button type="submit" class="btn btn-primary" name="add">Добавить игру</button>
                </div>
            </form>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Управление каталогом</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>
