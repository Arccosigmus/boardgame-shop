<?php
declare(strict_types=1);

require_once __DIR__ . '/../source/config.php';
require_once __DIR__ . '/../source/csrf.php';
require_once __DIR__ . '/../source/flash.php';
require_once __DIR__ . '/../source/auth.php';
require_once __DIR__ . '/../source/image_upload.php';

ensure_session();
require_role($pdo, ['manager', 'admin']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

csrf_verify($_POST['csrf_token'] ?? null);

$uploadedToRollback = null;
$redirectBack = 'manage.php';
$submittedFields = [];

try {
    if (isset($_POST['add'])) {
        $redirectBack = 'add.php';
        $submittedFields = [
            'category_id'   => (int)($_POST['category_id'] ?? 0),
            'title'         => trim((string)($_POST['title'] ?? '')),
            'description'   => trim((string)($_POST['description'] ?? '')),
            'price'         => trim((string)($_POST['price'] ?? '')),
            'stock'         => (int)($_POST['stock'] ?? 0),
            'min_players'   => (int)($_POST['min_players'] ?? 1),
            'max_players'   => (int)($_POST['max_players'] ?? 1),
            'play_time_min' => (int)($_POST['play_time_min'] ?? 30),
        ];

        $price = (float)str_replace(',', '.', $submittedFields['price']);
        $stock = max(0, $submittedFields['stock']);
        $minPlayers = max(1, $submittedFields['min_players']);
        $maxPlayers = max($minPlayers, $submittedFields['max_players']);
        $playTimeMin = max(1, $submittedFields['play_time_min']);

        if ($submittedFields['category_id'] <= 0) {
            throw new InvalidArgumentException('Выберите категорию игры.');
        }

        if ($submittedFields['title'] === '') {
            throw new InvalidArgumentException('Название игры обязательно.');
        }

        $imagePath = upload_game_image('image');
        $uploadedToRollback = $imagePath;

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            INSERT INTO products
                (category_id, title, description, price, image_path, stock, min_players, max_players, play_time_min, is_active)
            VALUES
                (:category_id, :title, :description, :price, :image_path, :stock, :min_players, :max_players, :play_time_min, 1)
        ");
        $stmt->execute([
            ':category_id'   => $submittedFields['category_id'],
            ':title'         => $submittedFields['title'],
            ':description'   => $submittedFields['description'],
            ':price'         => $price,
            ':image_path'    => $imagePath,
            ':stock'         => $stock,
            ':min_players'   => $minPlayers,
            ':max_players'   => $maxPlayers,
            ':play_time_min' => $playTimeMin,
        ]);
        $pdo->commit();

        set_flash_message('success', 'Игра «' . $submittedFields['title'] . '» успешно добавлена в каталог.');
        redirect_to('manage.php');
    }

    if (isset($_POST['toggle_active'])) {
        $redirectBack = 'manage.php';
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException('Некорректный ID записи.');
        }

        $stmtCheck = $pdo->prepare("SELECT id, title, is_active FROM products WHERE id = :id LIMIT 1");
        $stmtCheck->execute([':id' => $id]);
        $item = $stmtCheck->fetch();

        if (!$item) {
            throw new InvalidArgumentException('Игра не найдена в базе данных.');
        }

        $nextActive = ((int)($item['is_active'] ?? 1) === 1) ? 0 : 1;

        $stmtUpd = $pdo->prepare("UPDATE products SET is_active = :is_active WHERE id = :id");
        $stmtUpd->execute([
            ':is_active' => $nextActive,
            ':id'        => $id,
        ]);

        $statusText = $nextActive === 1 ? 'показана на витрине' : 'скрыта с витрины';
        set_flash_message('success', 'Игра «' . (string)$item['title'] . '» теперь ' . $statusText . '.');
        redirect_to('manage.php');
    }

    if (isset($_POST['update'])) {
        $id = (int)($_POST['id'] ?? 0);
        $redirectBack = $id > 0 ? ('edit.php?id=' . $id) : 'manage.php';
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $removeImage = isset($_POST['remove_image']);

        $submittedFields = [
            'category_id'   => (int)($_POST['category_id'] ?? 0),
            'title'         => trim((string)($_POST['title'] ?? '')),
            'description'   => trim((string)($_POST['description'] ?? '')),
            'price'         => trim((string)($_POST['price'] ?? '')),
            'stock'         => (int)($_POST['stock'] ?? 0),
            'min_players'   => (int)($_POST['min_players'] ?? 1),
            'max_players'   => (int)($_POST['max_players'] ?? 1),
            'play_time_min' => (int)($_POST['play_time_min'] ?? 30),
            'is_active'     => $isActive,
        ];

        $price = (float)str_replace(',', '.', $submittedFields['price']);
        $stock = max(0, $submittedFields['stock']);
        $minPlayers = max(1, $submittedFields['min_players']);
        $maxPlayers = max($minPlayers, $submittedFields['max_players']);
        $playTimeMin = max(1, $submittedFields['play_time_min']);

        if ($id <= 0 || $submittedFields['category_id'] <= 0 || $submittedFields['title'] === '') {
            throw new InvalidArgumentException('Заполните все обязательные поля корректно.');
        }

        $stmtOld = $pdo->prepare("SELECT image_path FROM products WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $existing = $stmtOld->fetch();

        if (!$existing) {
            $redirectBack = 'manage.php';
            throw new InvalidArgumentException('Игра не найдена в базе данных.');
        }

        $oldImage = is_string($existing['image_path'] ?? null) ? $existing['image_path'] : null;
        $newImage = upload_game_image('image');
        $uploadedToRollback = $newImage;

        if ($newImage !== null) {
            $finalImage = $newImage;
        } elseif ($removeImage) {
            $finalImage = null;
        } else {
            $finalImage = $oldImage;
        }

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            UPDATE products
            SET category_id = :category_id,
                title = :title,
                description = :description,
                price = :price,
                image_path = :image_path,
                stock = :stock,
                min_players = :min_players,
                max_players = :max_players,
                play_time_min = :play_time_min,
                is_active = :is_active
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'            => $id,
            ':category_id'   => $submittedFields['category_id'],
            ':title'         => $submittedFields['title'],
            ':description'   => $submittedFields['description'],
            ':price'         => $price,
            ':image_path'    => $finalImage,
            ':stock'         => $stock,
            ':min_players'   => $minPlayers,
            ':max_players'   => $maxPlayers,
            ':play_time_min' => $playTimeMin,
            ':is_active'     => $isActive,
        ]);
        $pdo->commit();

        $shouldDeleteOld = $oldImage !== null && $oldImage !== '' && (
            ($newImage !== null && $oldImage !== $newImage) ||
            ($newImage === null && $removeImage)
        );
        if ($shouldDeleteOld) {
            delete_game_image($oldImage);
        }

        set_flash_message('success', 'Изменения для игры «' . $submittedFields['title'] . '» сохранены.');
        redirect_to('manage.php');
    }

    if (isset($_POST['delete'])) {
        $redirectBack = 'manage.php';
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            throw new InvalidArgumentException('Некорректный ID записи.');
        }

        $stmtOld = $pdo->prepare("SELECT title, image_path FROM products WHERE id = :id LIMIT 1");
        $stmtOld->execute([':id' => $id]);
        $existing = $stmtOld->fetch();

        $oldImage = is_string($existing['image_path'] ?? null) ? $existing['image_path'] : null;
        $deletedTitle = is_string($existing['title'] ?? null) ? $existing['title'] : ('#' . $id);

        $pdo->beginTransaction();
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $pdo->commit();

        delete_game_image($oldImage);

        set_flash_message('success', 'Игра «' . $deletedTitle . '» удалена из каталога.');
        redirect_to('manage.php');
    }

    redirect_to('manage.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($uploadedToRollback !== null) {
        delete_game_image($uploadedToRollback);
    }

    set_flash_message('error', $e->getMessage(), $submittedFields);
    redirect_to($redirectBack);
}
