<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/db.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/auth.php';

start_secure_session();
$pdo = get_pdo();
$user = require_login($pdo);
$userId = (int) $user['id'];
$role = (string) $user['role'];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify($_POST['csrf_token'] ?? null);
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'request_role') {
        $requestedRole = (string) ($_POST['requested_role'] ?? '');
        $reasonRaw = $_POST['reason'] ?? '';
        $reason = is_string($reasonRaw) ? trim($reasonRaw) : '';

        if (!in_array($requestedRole, ['manager', 'admin'], true)) {
            $errors[] = 'Выберите корректную роль для заявки.';
        } elseif ($requestedRole === $role || ($role === 'admin')) {
            $errors[] = 'Эта роль уже назначена или у вас максимальные права.';
        } elseif (mb_strlen($reason) > 255) {
            $errors[] = 'Причина не должна превышать 255 символов.';
        } else {
            $checkStmt = $pdo->prepare(
                "SELECT id FROM role_requests WHERE user_id = :user_id AND status = 'pending' LIMIT 1"
            );
            $checkStmt->execute([':user_id' => $userId]);

            if ($checkStmt->fetch()) {
                $errors[] = 'У вас уже есть заявка на рассмотрении.';
            } else {
                $insStmt = $pdo->prepare(
                    'INSERT INTO role_requests (user_id, requested_role, reason, status)
                     VALUES (:user_id, :requested_role, :reason, :status)'
                );
                $insStmt->execute([
                    ':user_id' => $userId,
                    ':requested_role' => $requestedRole,
                    ':reason' => $reason,
                    ':status' => 'pending',
                ]);
                set_flash('success', 'Заявка на повышение роли отправлена администратору.');
                redirect_to('dashboard.php');
            }
        }
    } elseif ($action === 'review_request') {
        require_role($pdo, ['admin']);

        $requestIdRaw = $_POST['request_id'] ?? '';
        $decision = (string) ($_POST['decision'] ?? '');

        if (!is_string($requestIdRaw) || !ctype_digit($requestIdRaw) || !in_array($decision, ['approve', 'reject'], true)) {
            $errors[] = 'Некорректные параметры обработки заявки.';
        } else {
            $requestId = (int) $requestIdRaw;
            $pdo->beginTransaction();
            try {
                $reqStmt = $pdo->prepare(
                    "SELECT id, user_id, requested_role, status
                     FROM role_requests
                     WHERE id = :id
                     FOR UPDATE"
                );
                $reqStmt->execute([':id' => $requestId]);
                $reqRow = $reqStmt->fetch();

                if (!$reqRow || $reqRow['status'] !== 'pending') {
                    $pdo->rollBack();
                    $errors[] = 'Заявка уже обработана или не найдена.';
                } else {
                    $newStatus = $decision === 'approve' ? 'approved' : 'rejected';

                    $updReq = $pdo->prepare(
                        'UPDATE role_requests
                         SET status = :status, reviewed_by = :reviewed_by, reviewed_at = NOW()
                         WHERE id = :id'
                    );
                    $updReq->execute([
                        ':status' => $newStatus,
                        ':reviewed_by' => $userId,
                        ':id' => $requestId,
                    ]);

                    if ($decision === 'approve') {
                        $updUser = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
                        $updUser->execute([
                            ':role' => (string) $reqRow['requested_role'],
                            ':id' => (int) $reqRow['user_id'],
                        ]);
                    }

                    $pdo->commit();
                    set_flash(
                        'success',
                        $decision === 'approve' ? 'Заявка одобрена, роль пользователя обновлена.' : 'Заявка отклонена.'
                    );
                    redirect_to('dashboard.php');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (app_config()['security']['debug']) {
                    throw $e;
                }
                $errors[] = 'Ошибка при обработке заявки.';
            }
        }
    }
}

$myRequestsStmt = $pdo->prepare(
    'SELECT id, requested_role, reason, status, created_at, reviewed_at
     FROM role_requests
     WHERE user_id = :user_id
     ORDER BY id DESC
     LIMIT 5'
);
$myRequestsStmt->execute([':user_id' => $userId]);
$myRequests = $myRequestsStmt->fetchAll();

$pendingRequests = [];
if ($role === 'admin') {
    $pendingStmt = $pdo->query(
        "SELECT rr.id, rr.user_id, u.username, rr.requested_role, rr.reason, rr.created_at
         FROM role_requests rr
         JOIN users u ON u.id = rr.user_id
         WHERE rr.status = 'pending'
         ORDER BY rr.id ASC"
    );
    $pendingRequests = $pendingStmt->fetchAll();
}

$bodyClass = 'mode-industrial';
$pageTitle = 'Личный кабинет';
require_once __DIR__ . '/../source/views/header.php';
?>
<div class="dashboard-shell">
    <section class="dashboard-card">
        <h1 class="dashboard-title">Личный кабинет</h1>

        <p>Привет, <strong><?= e($user['username']) ?></strong>!</p>
        <div class="dashboard-meta-list">
            <span>ID пользователя: <code><?= e($user['id']) ?></code></span>
            <span>Текущая роль: <code><?= e($role) ?></code></span>
            <span>Дата регистрации: <code><?= e($user['created_at']) ?></code></span>
        </div>

        <?php if ($errors !== []): ?>
            <div class="alert alert-error">
                <ul class="alert-list">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($role !== 'admin'): ?>
            <hr class="dashboard-divider">
            <h2 class="dashboard-subtitle">Заявка на повышение роли</h2>
            <form method="post" action="dashboard.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="request_role">

                <div class="dashboard-field">
                    <label for="requested_role" class="dashboard-field__label">Желаемая роль</label>
                    <select id="requested_role" name="requested_role" class="select">
                        <?php if ($role === 'client'): ?>
                            <option value="manager">Менеджер (manager)</option>
                        <?php endif; ?>
                        <option value="admin">Администратор (admin)</option>
                    </select>
                </div>

                <div class="dashboard-field">
                    <label for="reason" class="dashboard-field__label">Комментарий / причина (до 255 символов)</label>
                    <input type="text" id="reason" name="reason" class="input" maxlength="255" placeholder="Например: управление каталогом и заявками">
                </div>

                <button type="submit" class="btn btn-primary">Отправить заявку</button>
            </form>
        <?php endif; ?>

        <?php if ($myRequests !== []): ?>
            <hr class="dashboard-divider">
            <h3 class="dashboard-subtitle">Мои заявки на роль</h3>
            <ul class="requests-list">
                <?php foreach ($myRequests as $req): ?>
                    <li>
                        Роль: <code><?= e($req['requested_role']) ?></code> —
                        статус: <strong><?= e($req['status']) ?></strong>
                        <?php if ((string) $req['reason'] !== ''): ?>
                            (<?= e($req['reason']) ?>)
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <?php if ($role === 'admin'): ?>
        <section class="dashboard-card">
            <h2 class="dashboard-subtitle">Заявки на повышение роли (ожидают решения)</h2>
            <?php if ($pendingRequests === []): ?>
                <p class="panel-card__lead">Новых заявок нет.</p>
            <?php else: ?>
                <?php foreach ($pendingRequests as $req): ?>
                    <div class="role-request-card">
                        <p class="role-request-card__user">
                            Пользователь: <strong><?= e($req['username']) ?></strong> (ID <code><?= e($req['user_id']) ?></code>)
                            запрашивает роль <code><?= e($req['requested_role']) ?></code>
                        </p>
                        <?php if ((string) $req['reason'] !== ''): ?>
                            <p class="role-request-card__reason">Причина: <?= e($req['reason']) ?></p>
                        <?php endif; ?>
                        <form method="post" action="dashboard.php" class="role-request-card__actions">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="review_request">
                            <input type="hidden" name="request_id" value="<?= e($req['id']) ?>">
                            <button type="submit" name="decision" value="approve" class="btn btn-primary btn-sm">Одобрить</button>
                            <button type="submit" name="decision" value="reject" class="btn btn-ghost btn-sm">Отклонить</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <form method="post" action="logout.php" class="dashboard-logout">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-ghost">Выйти</button>
    </form>
</div>
<?php
require_once __DIR__ . '/../source/views/footer.php';
