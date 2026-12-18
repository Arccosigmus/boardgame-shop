<?php
declare(strict_types=1);

/**
 * Возвращает абсолютный путь к директории загрузок обложек игр.
 */
function game_uploads_dir(): string
{
    $dir = __DIR__ . '/../public/uploads/games';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    return $dir;
}

/**
 * Загружает одно изображение игры и возвращает его безопасное имя файла (например "9f8e...jpg"),
 * либо null, если файл не был выбран. При ошибке выбрасывает RuntimeException с понятным текстом.
 */
function upload_game_image(string $fieldName = 'image', int $maxBytes = 5_242_880): ?string
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return null;
    }

    $file = $_FILES[$fieldName];

    // Защита от отправки нескольких файлов (массивов в $_FILES['image'])
    if (
        is_array($file['error'] ?? null)
        || is_array($file['tmp_name'] ?? null)
        || is_array($file['size'] ?? null)
    ) {
        throw new RuntimeException('Можно загрузить только один файл обложки.');
    }

    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Ошибка при загрузке файла изображения (код ' . $error . ').');
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Некорректный загруженный файл.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        $maxMb = round($maxBytes / 1_048_576, 1);
        throw new RuntimeException("Размер изображения должен быть больше 0 и не превышать {$maxMb} МБ.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);

    $allowedMimeToExt = [
        'image/jpeg' => '.jpg',
        'image/png'  => '.png',
        'image/webp' => '.webp',
    ];

    if (!is_string($mime) || !isset($allowedMimeToExt[$mime])) {
        throw new RuntimeException('Разрешены только изображения форматов JPG, PNG или WEBP.');
    }

    // Дополнительная проверка, что это действительно валидное изображение
    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false || ($imgInfo[0] ?? 0) <= 0 || ($imgInfo[1] ?? 0) <= 0) {
        throw new RuntimeException('Файл повреждён или не является изображением.');
    }

    $filename = bin2hex(random_bytes(16)) . $allowedMimeToExt[$mime];
    $targetDir = game_uploads_dir();
    $destination = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpPath, $destination)) {
        throw new RuntimeException('Не удалось сохранить изображение на сервере.');
    }

    @chmod($destination, 0644);
    return $filename;
}

/**
 * Удаляет файл обложки игры с диска, если имя файла безопасно и путь внутри uploads/games.
 */
function delete_game_image(?string $filename): void
{
    if ($filename === null || $filename === '') {
        return;
    }

    // Запрещаем любые пути с каталогами или traversal
    if (basename($filename) !== $filename || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $filename)) {
        return;
    }

    $baseDir = realpath(game_uploads_dir());
    if ($baseDir === false) {
        return;
    }

    $fullPath = realpath($baseDir . DIRECTORY_SEPARATOR . $filename);
    if ($fullPath === false) {
        return;
    }

    // Проверяем, что целевой файл строго внутри каталога загрузок
    $prefix = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (strncmp($fullPath, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

/**
 * Возвращает относительный URL для вывода обложки игры в <img src="...">
 * либо заглушку, если обложка не задана.
 */
function game_image_url(?string $filename, string $placeholderUrl = 'assets/no-cover.svg'): string
{
    if ($filename !== null && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $filename)) {
        return 'uploads/games/' . $filename;
    }
    return $placeholderUrl;
}