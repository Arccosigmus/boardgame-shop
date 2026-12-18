<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';

$currentAdmin = require_role($pdo, ['admin']);
$adminId = (int) $currentAdmin['id'];

$allowedRoles = ['client', 'manager', 'admin'];
$roleLabels = [
    'client'  => 'Клиент (client)',
    'manager' => 'Менеджер (manager)',
    'admin'   => 'Администратор (admin)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify($_POST['csrf_token'] ?? null);

    $action = (string) ($_POST['action'] ?? '');
    $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

    if (!$targetId || $targetId <= 0) {
        set_flash_message('error', 'Некорректный идентификатор пользователя.');
        redirect_to('users.php');
    }

    $targetStmt = $pdo->prepare(
        'SELECT id, username, role, is_active FROM users WHERE id = :id LIMIT 1'
    );
    $targetStmt->execute([':id' => $targetId]);
    $targetUser = $targetStmt->fetch();

    if (!$targetUser) {
        set_flash_message('error', 'Пользователь не найден.');
        redirect_to('users.php');
    }

    if ($action === 'change_role') {
        $newRole = (string) ($_POST['role'] ?? '');
        if (!in_array($newRole, $allowedRoles, true)) {
            set_flash_message('error', 'Выбрана недопустимая роль.');
            redirect_to('users.php');
        }

        if ($targetId === $adminId && $newRole !== 'admin') {
            set_flash_message('error', 'Нельзя снять роль администратора с собственного аккаунта.');
            redirect_to('users.php');
        }

        if ((string) $targetUser['role'] === 'admin' && $newRole !== 'admin') {
            $countStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != :id"
            );
            $countStmt->execute([':id' => $targetId]);
            if ((int) $countStmt->fetchColumn() === 0) {
                set_flash_message('error', 'В системе должен оставаться хотя бы один активный администратор.');
                redirect_to('users.php');
            }
        }

        $updateStmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $updateStmt->execute([
            ':role' => $newRole,
            ':id'   => $targetId,
        ]);

        set_flash_message(
            'success',
            'Роль пользователя «' . $targetUser['username'] . '» обновлена на ' . $newRole . '.'
        );
        redirect_to('users.php');
    }

    if ($action === 'toggle_active') {
        if ($targetId === $adminId) {
            set_flash_message('error', 'Нельзя деактивировать собственный аккаунт.');
            redirect_to('users.php');
        }

        $newActive = ((int) $targetUser['is_active'] === 1) ? 0 : 1;

        if ((string) $targetUser['role'] === 'admin' && $newActive === 0) {
            $countStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id != :id"
            );
            $countStmt->execute([':id' => $targetId]);
            if ((int) $countStmt->fetchColumn() === 0) {
                set_flash_message('error', 'Нельзя заблокировать единственного активного администратора.');
                redirect_to('users.php');
            }
        }

        $updateStmt = $pdo->prepare('UPDATE users SET is_active = :is_active WHERE id = :id');
        $updateStmt->execute([
            ':is_active' => $newActive,
            ':id'        => $targetId,
        ]);

        $stateText = $newActive === 1 ? 'активирован' : 'деактивирован';
        set_flash_message(
            'success',
            'Аккаунт «' . $targetUser['username'] . '» ' . $stateText . '.'
        );
        redirect_to('users.php');
    }

    set_flash_message('error', 'Неизвестное действие.');
    redirect_to('users.php');
}

$usersStmt = $pdo->query(
    'SELECT id, username, email, role, is_active, created_at
     FROM users
     ORDER BY id ASC'
);
$users = $usersStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Пользователи и роли — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-industrial">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'users'); ?>
        </div>
    </header>

    <main class="catalog-section page-main">
        <div class="container">
            <div class="admin-head">
                <div>
                    <span class="hero-eyebrow">Администрирование</span>
                    <h1 class="section-title admin-head__title">Пользователи и уровни доступа</h1>
                </div>
                <div class="admin-head__counter">
                    Всего аккаунтов: <strong><?= count($users) ?></strong>
                </div>
            </div>

            <?= render_flash_alert() ?>

            <div class="table-wrap table-wrap--card">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Пользователь</th>
                            <th>E-mail</th>
                            <th>Статус</th>
                            <th>Роль</th>
                            <th>Создан</th>
                            <th class="th-right">Доступ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <?php
                            $uid = (int) $u['id'];
                            $isSelf = ($uid === $adminId);
                            $isActive = ((int) $u['is_active'] === 1);
                            ?>
                            <tr>
                                <td class="col-nowrap col-id-muted">#<?= $uid ?></td>
                                <td class="row-title--strong">
                                    <?= e($u['username']) ?>
                                    <?php if ($isSelf): ?>
                                        <span class="self-badge">(вы)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-email-secondary"><?= e($u['email']) ?></td>
                                <td class="col-nowrap">
                                    <?php if ($isActive): ?>
                                        <span class="status-badge status-badge--active">
                                            Активен
                                        </span>
                                    <?php else: ?>
                                        <span class="status-badge status-badge--blocked">
                                            Заблокирован
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-nowrap">
                                    <form method="POST" action="users.php" class="role-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="change_role">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">
                                        <select name="role" class="select select--role" <?= $isSelf ? 'disabled' : '' ?>>
                                            <?php foreach ($roleLabels as $roleKey => $roleTitle): ?>
                                                <option value="<?= e($roleKey) ?>" <?= ((string) $u['role'] === $roleKey) ? 'selected' : '' ?>>
                                                    <?= e($roleTitle) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (!$isSelf): ?>
                                            <button type="submit" class="btn btn-primary btn-sm">Сохранить</button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                                <td class="col-nowrap col-date">
                                    <?= e((string) ($u['created_at'] ?? '')) ?>
                                </td>
                                <td class="col-nowrap td-right">
                                    <?php if (!$isSelf): ?>
                                        <form method="POST" action="users.php" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_active">
                                            <input type="hidden" name="user_id" value="<?= $uid ?>">
                                            <?php if ($isActive): ?>
                                                <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Заблокировать доступ для <?= e($u['username']) ?>?');">
                                                    Заблокировать
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" class="btn btn-ghost btn-sm">
                                                    Разблокировать
                                                </button>
                                            <?php endif; ?>
                                        </form>
                                    <?php else: ?>
                                        <span class="session-label">Текущая сессия</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Управление доступом</span>
            <span>Роли: client / manager / admin</span>
        </div>
    </footer>
</body>
</html>
