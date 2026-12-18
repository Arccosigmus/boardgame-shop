<?php
declare(strict_types=1);

require_once __DIR__ . '/image_upload.php';

/**
 * Список всех настольных игр (с названием категории, если таблица categories подключена).
 * @return array<int, array<string, mixed>>
 */
function list_games(PDO $pdo): array
{
    $sql = 'SELECT p.id, p.title, p.category_id, p.description, p.price, p.image_path, p.stock, p.is_active,
                   c.name AS category_name
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            ORDER BY p.id DESC';

    return $pdo->query($sql)->fetchAll();
}

/**
 * Получает одну игру по ID.
 * @return array<string, mixed>|null
 */
function find_game_by_id(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, title, category_id, description, price, image_path, stock, is_active
         FROM products
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Создаёт игру вместе с опциональной обложкой.
 * Возвращает ID созданной записи.
 */
function create_game_with_image(PDO $pdo, array $input, string $fileField = 'image'): int
{
    $uploadedFilename = null;

    try {
        $uploadedFilename = upload_game_image($fileField);

        $stmt = $pdo->prepare(
            'INSERT INTO products (title, category_id, description, price, image_path, stock, is_active)
             VALUES (:title, :category_id, :description, :price, :image_path, :stock, :is_active)'
        );
        $stmt->execute([
            ':title' => $input['title'],
            ':category_id' => $input['category_id'] !== null ? (int) $input['category_id'] : null,
            ':description' => $input['description'],
            ':price' => $input['price'],
            ':image_path' => $uploadedFilename,
            ':stock' => (int) $input['stock'],
            ':is_active' => (int) ($input['is_active'] ?? 1),
        ]);

        return (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        // Если запись в БД не прошла, не оставляем загруженный файл на диске
        delete_game_image($uploadedFilename);
        throw $e;
    }
}

/**
 * Обновляет игру. Если загружен новый файл — сохраняет его, обновляет image_path
 * и удаляет старый файл обложки. Если новый файл не выбран — старая обложка сохраняется.
 */
function update_game_with_image(PDO $pdo, int $id, array $input, string $fileField = 'image'): bool
{
    $existing = find_game_by_id($pdo, $id);
    if ($existing === null) {
        return false;
    }

    $oldImage = $existing['image_path'] ?? null;
    $newImage = null;

    try {
        $newImage = upload_game_image($fileField);
        $finalImage = $newImage !== null ? $newImage : $oldImage;

        $stmt = $pdo->prepare(
            'UPDATE products
             SET title = :title,
                 category_id = :category_id,
                 description = :description,
                 price = :price,
                 image_path = :image_path,
                 stock = :stock,
                 is_active = :is_active
             WHERE id = :id'
        );
        $stmt->execute([
            ':title' => $input['title'],
            ':category_id' => $input['category_id'] !== null ? (int) $input['category_id'] : null,
            ':description' => $input['description'],
            ':price' => $input['price'],
            ':image_path' => $finalImage,
            ':stock' => (int) $input['stock'],
            ':is_active' => (int) ($input['is_active'] ?? 1),
            ':id' => $id,
        ]);

        // Новый файл успешно привязан в БД — удаляем прежний файл обложки
        if ($newImage !== null && is_string($oldImage) && $oldImage !== '' && $oldImage !== $newImage) {
            delete_game_image($oldImage);
        }

        return true;
    } catch (Throwable $e) {
        delete_game_image($newImage);
        throw $e;
    }
}

/**
 * Удаляет игру из БД и удаляет связанный файл обложки с диска.
 */
function delete_game_with_image(PDO $pdo, int $id): bool
{
    $existing = find_game_by_id($pdo, $id);
    if ($existing === null) {
        return false;
    }

    $oldImage = $existing['image_path'] ?? null;

    $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);

    if ($stmt->rowCount() > 0) {
        delete_game_image(is_string($oldImage) ? $oldImage : null);
        return true;
    }

    return false;
}