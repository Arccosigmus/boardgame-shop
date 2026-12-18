<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';
require_once __DIR__ . '/../source/promo_service.php';

ensure_session();
require_role($pdo, ['manager', 'admin']);

$promoCodesList = fetch_all_promo_codes($pdo);
$oldPromo = pull_flash_old();
$pCode = (string)($oldPromo['code'] ?? '');
$pType = (string)($oldPromo['discount_type'] ?? 'percent');
$pValue = (string)($oldPromo['discount_value'] ?? '');
$pMinAmount = (string)($oldPromo['min_amount'] ?? '0');
$pStartsAt = (string)($oldPromo['starts_at'] ?? '');
$pEndsAt = (string)($oldPromo['ends_at'] ?? '');
$pActive = isset($oldPromo['is_active']) ? !empty($oldPromo['is_active']) : true;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Промокоды — Настольный клуб</title>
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
                <h1 class="section-title">Промокоды</h1>
                <span class="section-count">Всего: <?= count($promoCodesList) ?></span>
            </div>

            <?= render_flash_alert() ?>

            <section class="panel-card panel-card--lg">
                <div class="panel-card__header">
                    <div>
                        <h2 class="panel-card__heading">Новый промокод</h2>
                        <p class="panel-card__lead">
                            Создание, включение и удаление промокодов для скидки на заказ от заданной суммы.
                        </p>
                    </div>
                </div>

                <form method="POST" action="promo_action.php" class="form-card form-card--fluid">
                    <?= csrf_field() ?>

                    <div class="form-stack">
                        <div>
                            <label for="promo_code_input" class="field-label">Код (например: CLUB10)</label>
                            <input id="promo_code_input" type="text" name="code" class="input" placeholder="CLUB10" value="<?= e($pCode) ?>" required>
                        </div>

                        <div>
                            <label for="promo_discount_type" class="field-label">Тип скидки</label>
                            <select id="promo_discount_type" name="discount_type" class="input">
                                <option value="percent" <?= $pType === 'percent' ? 'selected' : '' ?>>Процент (%)</option>
                                <option value="fixed" <?= $pType === 'fixed' ? 'selected' : '' ?>>Фиксированная сумма (₽)</option>
                            </select>
                        </div>

                        <div>
                            <label for="promo_discount_value" class="field-label">Размер скидки</label>
                            <input id="promo_discount_value" type="text" name="discount_value" class="input" placeholder="10 или 500" value="<?= e($pValue) ?>" required>
                        </div>

                        <div>
                            <label for="promo_min_amount" class="field-label">Минимальная сумма заказа (₽)</label>
                            <input id="promo_min_amount" type="text" name="min_amount" class="input" value="<?= e($pMinAmount) ?>">
                        </div>

                        <div>
                            <label for="promo_starts_at" class="field-label">Начало действия (необязательно)</label>
                            <input id="promo_starts_at" type="datetime-local" name="starts_at" class="input" value="<?= e($pStartsAt) ?>">
                        </div>

                        <div>
                            <label for="promo_ends_at" class="field-label">Окончание действия (необязательно)</label>
                            <input id="promo_ends_at" type="datetime-local" name="ends_at" class="input" value="<?= e($pEndsAt) ?>">
                        </div>

                        <div>
                            <label class="field-label">
                                <input type="checkbox" name="is_active" value="1" <?= $pActive ? 'checked' : '' ?>>
                                Активен
                            </label>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Добавить промокод</button>
                        </div>
                    </div>
                </form>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Код</th>
                                <th>Скидка</th>
                                <th>От суммы</th>
                                <th>Период</th>
                                <th>Статус</th>
                                <th>Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($promoCodesList === []): ?>
                                <tr>
                                    <td colspan="7" class="td-empty">Промокоды пока не созданы.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($promoCodesList as $pr): ?>
                                    <?php
                                    $pValText = $pr['discount_type'] === 'percent'
                                        ? '-' . rtrim(rtrim((string)$pr['discount_value'], '0'), '.') . '%'
                                        : '-' . number_format((float)$pr['discount_value'], 2, '.', ' ') . ' ₽';
                                    $pPeriod = ($pr['starts_at'] ? date('d.m.Y H:i', strtotime((string)$pr['starts_at'])) : 'сразу')
                                        . ' — '
                                        . ($pr['ends_at'] ? date('d.m.Y H:i', strtotime((string)$pr['ends_at'])) : 'бессрочно');
                                    $isPrActive = (int)($pr['is_active'] ?? 0) === 1;
                                    ?>
                                    <tr>
                                        <td class="col-nowrap">#<?= (int)$pr['id'] ?></td>
                                        <td class="col-nowrap"><strong><?= e((string)$pr['code']) ?></strong></td>
                                        <td class="col-nowrap"><?= e($pValText) ?></td>
                                        <td class="col-nowrap"><?= number_format((float)($pr['min_amount'] ?? 0), 2, '.', ' ') ?> ₽</td>
                                        <td class="col-nowrap"><?= e($pPeriod) ?></td>
                                        <td class="col-nowrap"><?= $isPrActive ? 'Активен' : 'Выключен' ?></td>
                                        <td class="col-nowrap">
                                            <div class="row-actions">
                                                <form method="POST" action="promo_action.php" class="inline-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="promo_id" value="<?= (int)$pr['id'] ?>">
                                                    <button type="submit" name="toggle_promo" class="btn btn-ghost btn-sm">
                                                        <?= $isPrActive ? 'Выключить' : 'Включить' ?>
                                                    </button>
                                                </form>
                                                <form method="POST" action="promo_action.php" class="inline-form" onsubmit="return confirm('Удалить промокод?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="promo_id" value="<?= (int)$pr['id'] ?>">
                                                    <button type="submit" name="delete_promo" class="btn btn-danger btn-sm">Удалить</button>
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
            <span>Настольный клуб • Управление промокодами</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>
