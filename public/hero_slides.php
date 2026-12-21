<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/image_upload.php';
require_once __DIR__ . '/../source/hero_service.php';

ensure_session();
require_login($pdo);

if (!can_edit_catalog($pdo)) {
    set_flash_message('error', 'Недостаточно прав для доступа к управлению слайдами.');
    redirect_to('account.php');
}

$stats = fetch_hero_stats($pdo);
$slides = fetch_all_hero_slides($pdo);
$gradients = hero_gradient_presets();

$editId = (int)($_GET['edit'] ?? 0);
$editing = $editId > 0 ? find_hero_slide($pdo, $editId) : null;

$form = $editing ?? [
    'id'              => 0,
    'eyebrow'         => 'Вечерний клуб',
    'title'           => '',
    'subtitle'        => '',
    'badge'           => '',
    'btn_label'       => 'Перейти к каталогу',
    'btn_url'         => '#catalog',
    'secondary_label' => '',
    'secondary_url'   => '',
    'bg_type'         => 'color',
    'bg_value'        => '#2b241f',
    'text_theme'      => 'light',
    'sort_order'      => 0,
    'is_active'       => 1,
    'starts_at'       => '',
    'ends_at'         => '',
];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hero-слайды — Настольный клуб</title>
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
                <h1 class="section-title">Мини-странички главного экрана</h1>
                <div class="panel-card__header-actions">
                    <a href="staff.php" class="btn btn-ghost btn-sm">Назад в панель</a>
                    <a href="index.php" class="btn btn-ghost btn-sm">Смотреть на главной</a>
                </div>
            </div>

            <?= render_flash_alert() ?>

            <div class="metrics-grid">
                <div class="metric-card">
                    <div class="metric-card__value"><?= $stats['total'] ?></div>
                    <div class="metric-card__label">Всего слайдов</div>
                </div>
                <div class="metric-card">
                    <div class="metric-card__value"><?= $stats['active'] ?></div>
                    <div class="metric-card__label">Активных</div>
                </div>
                <div class="metric-card">
                    <div class="metric-card__value"><?= $stats['disabled'] ?></div>
                    <div class="metric-card__label">Выключенных</div>
                </div>
            </div>

            <section class="panel-card panel-card--lg">
                <h2 class="panel-card__heading">
                    <?= $editing ? ('Редактирование слайда #' . (int)$editing['id']) : 'Новая мини-страничка' ?>
                </h2>

                <form method="POST" action="hero_action.php" enctype="multipart/form-data" class="form-grid">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">

                    <div class="form-row">
                        <label class="field">
                            <span>Надзаголовок</span>
                            <input type="text" name="eyebrow" class="input" value="<?= e((string)$form['eyebrow']) ?>">
                        </label>
                        <label class="field">
                            <span>Плашка (например, Акция / Новинка)</span>
                            <input type="text" name="badge" class="input" value="<?= e((string)$form['badge']) ?>">
                        </label>
                    </div>

                    <label class="field">
                        <span>Заголовок *</span>
                        <input type="text" name="title" class="input" required value="<?= e((string)$form['title']) ?>">
                    </label>

                    <label class="field">
                        <span>Подзаголовок</span>
                        <textarea name="subtitle" class="input" rows="2"><?= e((string)$form['subtitle']) ?></textarea>
                    </label>

                    <div class="form-row">
                        <label class="field">
                            <span>Текст главной кнопки</span>
                            <input type="text" name="btn_label" class="input" value="<?= e((string)$form['btn_label']) ?>">
                        </label>
                        <label class="field">
                            <span>Ссылка главной кнопки</span>
                            <input type="text" name="btn_url" class="input" placeholder="index.php?only_discounted=1" value="<?= e((string)$form['btn_url']) ?>">
                        </label>
                    </div>

                    <div class="form-row">
                        <label class="field">
                            <span>Текст второй кнопки</span>
                            <input type="text" name="secondary_label" class="input" value="<?= e((string)$form['secondary_label']) ?>">
                        </label>
                        <label class="field">
                            <span>Ссылка второй кнопки</span>
                            <input type="text" name="secondary_url" class="input" placeholder="register.php" value="<?= e((string)$form['secondary_url']) ?>">
                        </label>
                    </div>

                    <div class="form-row">
                        <label class="field">
                            <span>Тип фона</span>
                            <select name="bg_type" id="heroBgType" class="select">
                                <option value="color"<?= $form['bg_type'] === 'color' ? ' selected' : '' ?>>Заливка цветом</option>
                                <option value="gradient"<?= $form['bg_type'] === 'gradient' ? ' selected' : '' ?>>Градиент</option>
                                <option value="image"<?= $form['bg_type'] === 'image' ? ' selected' : '' ?>>Картинка 16:9</option>
                            </select>
                        </label>

                        <label class="field">
                            <span>Тема текста</span>
                            <select name="text_theme" class="select">
                                <option value="light"<?= $form['text_theme'] === 'light' ? ' selected' : '' ?>>Светлый текст (тёмный фон)</option>
                                <option value="dark"<?= $form['text_theme'] === 'dark' ? ' selected' : '' ?>>Тёмный текст (светлый фон)</option>
                            </select>
                        </label>
                    </div>

                    <div class="form-row" data-bg-panel="color">
                        <label class="field">
                            <span>Цвет фона (HEX)</span>
                            <input type="color" name="bg_color" class="input" value="<?= e($form['bg_type'] === 'color' ? (string)$form['bg_value'] : '#2b241f') ?>">
                        </label>
                    </div>

                    <div class="form-row" data-bg-panel="gradient">
                        <label class="field">
                            <span>Пресет градиента</span>
                            <select name="bg_gradient_preset" class="select">
                                <?php foreach ($gradients as $key => $preset): ?>
                                    <option value="<?= e($key) ?>"<?= ($form['bg_type'] === 'gradient' && $form['bg_value'] === $preset['css']) ? ' selected' : '' ?>>
                                        <?= e($preset['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>

                    <div class="form-row" data-bg-panel="image">
                        <label class="field">
                            <span>Картинка 16:9 (JPG, PNG, WEBP, до 4 МБ)</span>
                            <input type="file" name="bg_image" class="input" accept="image/jpeg,image/png,image/webp">
                            <?php if ($form['bg_type'] === 'image' && !empty($form['bg_value'])): ?>
                                <small class="field-hint">Текущий файл: <?= e((string)$form['bg_value']) ?></small>
                            <?php endif; ?>
                        </label>
                    </div>

                    <div class="form-row">
                        <label class="field">
                            <span>Порядок (sort_order)</span>
                            <input type="number" name="sort_order" class="input" value="<?= (int)$form['sort_order'] ?>">
                        </label>
                        <label class="field">
                            <span>Начало показа</span>
                            <input type="datetime-local" name="starts_at" class="input" value="<?= e(!empty($form['starts_at']) ? date('Y-m-d\TH:i', strtotime((string)$form['starts_at'])) : '') ?>">
                        </label>
                        <label class="field">
                            <span>Окончание показа</span>
                            <input type="datetime-local" name="ends_at" class="input" value="<?= e(!empty($form['ends_at']) ? date('Y-m-d\TH:i', strtotime((string)$form['ends_at'])) : '') ?>">
                        </label>
                    </div>

                    <label class="filter-check">
                        <input type="checkbox" name="is_active" value="1"<?= (int)$form['is_active'] === 1 ? ' checked' : '' ?>>
                        <span>Активна на главной странице</span>
                    </label>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary btn-sm">Сохранить</button>
                        <?php if ($editing): ?>
                            <a href="hero_slides.php" class="btn btn-ghost btn-sm">Отмена</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <section class="panel-card panel-card--lg">
                <h2 class="panel-card__heading">Список мини-страничек</h2>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Порядок</th>
                                <th>Фон</th>
                                <th>Заголовок и кнопка</th>
                                <th>Статус</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($slides as $slide): ?>
                                <tr>
                                    <td><?= (int)$slide['id'] ?></td>
                                    <td><?= (int)$slide['sort_order'] ?></td>
                                    <td>
                                        <span class="hero-thumb" style="<?= hero_slide_style_attr($slide) ?>"></span>
                                        <small><?= e((string)$slide['bg_type']) ?></small>
                                    </td>
                                    <td>
                                        <strong><?= e((string)$slide['title']) ?></strong>
                                        <?php if (!empty($slide['btn_label'])): ?>
                                            <div><small><?= e((string)$slide['btn_label']) ?> → <?= e((string)$slide['btn_url']) ?></small></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= (int)$slide['is_active'] === 1 ? 'Активен' : 'Выкл' ?></td>
                                    <td class="table-actions">
                                        <a href="hero_slides.php?edit=<?= (int)$slide['id'] ?>" class="btn btn-ghost btn-sm">Изменить</a>

                                        <form method="POST" action="hero_action.php" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?= (int)$slide['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm">
                                                <?= (int)$slide['is_active'] === 1 ? 'Скрыть' : 'Включить' ?>
                                            </button>
                                        </form>

                                        <form method="POST" action="hero_action.php" class="inline-form" onsubmit="return confirm('Удалить мини-страничку?');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int)$slide['id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm">Удалить</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <script>
    (() => {
        const select = document.getElementById('heroBgType');
        const panels = document.querySelectorAll('[data-bg-panel]');
        if (!select || !panels.length) return;
        const sync = () => {
            panels.forEach((p) => {
                p.hidden = p.getAttribute('data-bg-panel') !== select.value;
            });
        };
        select.addEventListener('change', sync);
        sync();
    })();
    </script>
</body>
</html>
