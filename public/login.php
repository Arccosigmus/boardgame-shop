<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';

ensure_session();

if (current_user($pdo) !== null) {
    redirect_to('index.php');
}

$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify($_POST['csrf_token'] ?? null);

    $rawUsername = $_POST['username'] ?? '';
    $rawPassword = $_POST['password'] ?? '';

    $username = is_string($rawUsername) ? trim($rawUsername) : '';
    $password = is_string($rawPassword) ? $rawPassword : '';
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $identifier = mb_strtolower($username);

    if ($username === '' || $password === '') {
        set_flash_message('error', 'Введите логин и пароль.');
    } elseif (is_rate_limited($pdo, $identifier, $ip)) {
        $minutes = (int) auth_security_config()['lockout_minutes'];
        set_flash_message('error', "Слишком много неудачных попыток входа. Повторите через {$minutes} мин.");
    } else {
        $stmt = $pdo->prepare(
            'SELECT id, username, password_hash, role, is_active FROM users WHERE username = :username LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, (string) $user['password_hash'])) {
            if ((int) ($user['is_active'] ?? 0) !== 1) {
                set_flash_message('error', 'Аккаунт деактивирован. Обратитесь к администратору.');
            } else {
                if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    if ($newHash !== false) {
                        $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
                        $upd->execute([
                            ':hash' => $newHash,
                            ':id'   => (int) $user['id'],
                        ]);
                    }
                }

                clear_login_attempts($pdo, $identifier, $ip);
                login_user((int) $user['id']);
                set_flash_message('success', 'Вы успешно вошли в систему.');
                redirect_to('index.php');
            }
        } else {
            record_failed_attempt($pdo, $identifier, $ip);
            set_flash_message('error', 'Неверный логин или пароль.');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Вход — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-lounge">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <nav class="nav-links">
                <a href="index.php" class="nav-link">Витрина</a>
                <a href="register.php" class="btn btn-ghost btn-sm">Регистрация</a>
            </nav>
        </div>
    </header>

    <main class="form-page-wrapper">
        <div class="form-card form-card--narrow">
            <h1>Вход в аккаунт</h1>
            <?= render_flash_alert() ?>

            <form method="post" action="login.php" class="form-stack">
                <?= csrf_field() ?>

                <div>
                    <label for="username" class="field-label">Логин</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        class="input"
                        value="<?= e($username) ?>"
                        required
                        autocomplete="username"
                        autofocus
                    >
                </div>

                <div>
                    <label for="password" class="field-label">Пароль</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="input"
                        required
                        autocomplete="current-password"
                    >
                </div>

                <div class="form-actions form-actions--auth">
                    <a href="register.php" class="nav-link nav-link--inline">Создать аккаунт</a>
                    <button type="submit" class="btn btn-primary">Войти</button>
                </div>
            </form>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Авторизация</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>