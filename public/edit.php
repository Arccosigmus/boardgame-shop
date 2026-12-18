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

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    redirect_to('manage.php');
}

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();

$stmt = $pdo->prepare("
    SELECT id, category_id, title, description, price, image_path, stock, min_players, max_players, play_time_min, is_active
    FROM products
    WHERE id = :id
    LIMIT 1
");
$stmt->execute([':id' => $id]);
$product = $stmt->fetch();

if (!$product) {
    set_flash_message('error', 'Карточка игры не найдена.');
    redirect_to('manage.php');
}

$old = pull_flash_old();
$currentImage = $product['image_path'] ?? null;
$hasCurrentImage = is_string($currentImage) && $currentImage !== '';

$valCategoryId  = isset($old['category_id']) ? (int)$old['category_id'] : (int)$product['category_id'];
$valTitle       = (string)($old['title'] ?? $product['title']);
$valDescription = (string)($old['description'] ?? $product['description']);
$valPrice       = (string)($old['price'] ?? $product['price']);
$valStock       = isset($old['stock']) ? (int)$old['stock'] : (int)$product['stock'];
$valMinPlayers  = isset($old['min_players']) ? (int)$old['min_players'] : (int)$product['min_players'];
$valMaxPlayers  = isset($old['max_players']) ? (int)$old['max_players'] : (int)$product['max_players'];
$valPlayTime    = isset($old['play_time_min']) ? (int)$old['play_time_min'] : (int)$product['play_time_min'];
$valIsActive    = isset($old['is_active']) ? ((int)$old['is_active'] === 1) : ((int)($product['is_active'] ?? 1) === 1);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Изменение игры — Настольный клуб</title>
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

    <main class="form-page-wrapper">
        <div class="form-card">
            <h1>Изменение игры</h1>
            <?= render_flash_alert() ?>

            <form method="POST" action="action.php" enctype="multipart/form-data" class="form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">

                <div>
                    <label for="category_id" class="field-label">Категория</label>
                    <select id="category_id" name="category_id" class="select" required>
                        <?php foreach ($categories as $cat): ?>
                            <?php $catId = (int)$cat['id']; ?>
                            <?php $selected = ($catId === $valCategoryId) ? ' selected' : ''; ?>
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
                        placeholder="Название"
                        value="<?= htmlspecialchars($valTitle, ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                </div>

                <div>
                    <label for="description" class="field-label">Описание</label>
                    <textarea
                        id="description"
                        name="description"
                        class="textarea"
                        placeholder="Описание"
                        required
                    ><?= htmlspecialchars($valDescription, ENT_QUOTES, 'UTF-8') ?></textarea>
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
                            placeholder="Цена (₽)"
                            value="<?= htmlspecialchars($valPrice, ENT_QUOTES, 'UTF-8') ?>"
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
                            value="<?= $valStock ?>"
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
                            value="<?= $valMinPlayers ?>"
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
                            value="<?= $valMaxPlayers ?>"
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
                        value="<?= $valPlayTime ?>"
                        required
                    >
                </div>

                <label class="checkbox-row">
                    <input
                        type="checkbox"
                        name="is_active"
                        value="1"
                        <?= $valIsActive ? 'checked' : '' ?>
                    >
                    <span>Показывать карточку на пользовательской витрине</span>
                </label>

                <div class="cover-preview-box">
                    <span class="cover-preview-box__label">Текущая обложка:</span>
                    <?php if ($hasCurrentImage): ?>
                        <img
                            src="<?= htmlspecialchars(game_image_url($currentImage, ''), ENT_QUOTES, 'UTF-8') ?>"
                            alt="Текущая обложка"
                            class="cover-preview-box__img"
                        >
                        <label class="checkbox-row checkbox-row--compact">
                            <input type="checkbox" name="remove_image" value="1">
                            <span>Удалить текущую обложку при сохранении</span>
                        </label>
                    <?php else: ?>
                        <span class="cover-preview-box__empty">Обложка не загружена</span>
                    <?php endif; ?>
                </div>

                <div>
                    <label for="image" class="field-label">
                        Заменить обложку (оставьте пустым, чтобы сохранить текущую или удалить по чекбоксу выше)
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
                    <button type="submit" class="btn btn-primary" name="update">Сохранить изменения</button>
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
