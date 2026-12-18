<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/ui_permissions.php';

ensure_session();

if (is_logged_in($pdo)) {
    redirect_to('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify($_POST['csrf_token'] ?? null);

    $username = trim((string) ($_POST['username'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

    $oldInput = [
        'username' => $username,
        'email'    => $email,
    ];

    $errors = [];

    if ($username === '' || mb_strlen($username) < 3 || mb_strlen($username) > 120) {
        $errors[] = 'Логин должен содержать от 3 до 120 символов.';
    } elseif (!preg_match('/^[a-zA-Z0-9_.-]+$/u', $username)) {
        $errors[] = 'Логин может содержать только латинские буквы, цифры, точки, дефисы и подчёркивания.';
    }

    if ($email === '' || mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Введите корректный адрес электронной почты.';
    }

    $passwordLen = mb_strlen($password);
    if ($passwordLen < 8 || $passwordLen > 72) {
        $errors[] = 'Пароль должен быть длиной от 8 до 72 символов.';
    } elseif ($password !== $passwordConfirm) {
        $errors[] = 'Пароли не совпадают.';
    }

    if ($errors === []) {
        try {
            $checkStmt = $pdo->prepare(
                'SELECT id, username, email
                 FROM users
                 WHERE username = :username OR email = :email
                 LIMIT 1'
            );
            $checkStmt->execute([
                ':username' => $username,
                ':email'    => $email,
            ]);
            $existing = $checkStmt->fetch();

            if ($existing) {
                if (strcasecmp((string) $existing['username'], $username) === 0) {
                    $errors[] = 'Пользователь с таким логином уже зарегистрирован.';
                }
                if (strcasecmp((string) $existing['email'], $email) === 0) {
                    $errors[] = 'Этот e-mail уже привязан к другому аккаунту.';
                }
            }
        } catch (PDOException $e) {
            if ((auth_security_config()['debug'] ?? false) === true) {
                throw $e;
            }
            $errors[] = 'Не удалось проверить уникальность данных. Попробуйте позже.';
        }
    }

    if ($errors !== []) {
        set_flash_message('error', implode(' ', $errors), $oldInput);
        redirect_to('register.php');
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        set_flash_message('error', 'Не удалось надёжно обработать пароль. Попробуйте позже.', $oldInput);
        redirect_to('register.php');
    }

    try {
        $insertStmt = $pdo->prepare(
            'INSERT INTO users (username, email, password_hash, role, is_active)
             VALUES (:username, :email, :password_hash, :role, 1)'
        );
        $insertStmt->execute([
            ':username'      => $username,
            ':email'         => $email,
            ':password_hash' => $passwordHash,
            ':role'          => 'client',
        ]);

        $newUserId = (int) $pdo->lastInsertId();
        login_user($newUserId);

        set_flash_message('success', 'Аккаунт создан. Добро пожаловать в Настольный клуб!');
        redirect_to('index.php');
    } catch (PDOException $e) {
        if ((auth_security_config()['debug'] ?? false) === true) {
            throw $e;
        }
        if ((string) $e->getCode() === '23000') {
            set_flash_message('error', 'Такой логин или e-mail уже занят.', $oldInput);
        } else {
            set_flash_message('error', 'Ошибка при регистрации. Попробуйте позже.', $oldInput);
        }
        redirect_to('register.php');
    }
}

$old = pull_flash_old();
$oldUsername = (string) ($old['username'] ?? '');
$oldEmail = (string) ($old['email'] ?? '');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Регистрация — Настольный клуб</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="mode-lounge">
    <header class="topbar">
        <div class="container topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">BG</span>
                <span>Настольный клуб</span>
            </a>

            <?php render_header_nav($pdo, 'register'); ?>
        </div>
    </header>

    <main class="catalog-section auth-page-main">
        <div class="container auth-page-container">
            <div class="auth-card">
                <h1 class="section-title auth-card__title">Регистрация</h1>

                <?= render_flash_alert() ?>

                <form method="POST" action="register.php" class="auth-form">
                    <?= csrf_field() ?>

                    <div>
                        <label for="username" class="field-label">
                            Логин
                        </label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            class="input"
                            required
                            maxlength="120"
                            value="<?= e($oldUsername) ?>"
                            autocomplete="username"
                        >
                    </div>

                    <div>
                        <label for="email" class="field-label">
                            Электронная почта
                        </label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="input"
                            required
                            maxlength="190"
                            value="<?= e($oldEmail) ?>"
                            autocomplete="email"
                        >
                    </div>

                    <div>
                        <label for="password" class="field-label">
                            Пароль (8–72 символа)
                        </label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="input"
                            required
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                        >
                    </div>

                    <div>
                        <label for="password_confirm" class="field-label">
                            Повторите пароль
                        </label>
                        <input
                            type="password"
                            id="password_confirm"
                            name="password_confirm"
                            class="input"
                            required
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                        >
                    </div>

                    <div class="form-actions form-actions--auth">
                        <a href="login.php" class="auth-alt-link">Уже есть аккаунт</a>
                        <button type="submit" class="btn btn-primary">Зарегистрироваться</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <footer class="footer">
        <div class="container footer-inner">
            <span>Настольный клуб • Регистрация</span>
            <span>Архитектура: public / source • Безопасность: PDO, CSRF, PRG</span>
        </div>
    </footer>
</body>
</html>