<?php
declare(strict_types=1);

$envCandidates = [
    __DIR__ . '/../../tg-payment-bot/.env',
    __DIR__ . '/../.env',
];

foreach ($envCandidates as $envPath) {
    if (!is_file($envPath) || !is_readable($envPath)) {
        continue;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        continue;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $parts = explode('=', $trimmed, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $key = trim($parts[0]);
        $val = trim($parts[1]);

        if (
            (str_starts_with($val, '"') && str_ends_with($val, '"')) ||
            (str_starts_with($val, "'") && str_ends_with($val, "'"))
        ) {
            $val = substr($val, 1, -1);
        }

        if ($key !== '' && getenv($key) === false && !array_key_exists($key, $_ENV)) {
            putenv($key . '=' . $val);
            $_ENV[$key] = $val;
        }
    }

    break;
}

$host = (string)($_ENV['DB_HOST'] ?? getenv('DB_HOST') ?? '127.0.0.1');
$db   = (string)($_ENV['DB_NAME'] ?? getenv('DB_NAME') ?? 'boardgame_shop');
$user = (string)($_ENV['DB_USER'] ?? getenv('DB_USER') ?? 'root');
$pass = (string)($_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?? '');
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};dbname={$db};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    exit('Ошибка подключения к базе данных.');
}
