<?php
declare(strict_types=1);

/**
 * Загружает список категорий для фильтра.
 * @return array<int, array<string, mixed>>
 */
function fetch_categories(PDO $pdo): array
{
    return $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll();
}

/**
 * Ищет активные игры по фильтру (поиск, категория, число игроков, сортировка).
 * @param array{q?: string, category_id?: int, players?: string, sort?: string} $filters
 * @return array<int, array<string, mixed>>
 */
function fetch_catalog_games(PDO $pdo, array $filters = []): array
{
    $where = ['p.is_active = 1'];
    $params = [];

    $q = trim((string)($filters['q'] ?? ''));
    if ($q !== '') {
        $where[] = '(p.title LIKE :q_title OR p.description LIKE :q_desc)';
        $like = '%' . $q . '%';
        $params[':q_title'] = $like;
        $params[':q_desc'] = $like;
    }

    $categoryId = (int)($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $where[] = 'p.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }

    $players = (string)($filters['players'] ?? '');
    switch ($players) {
        case '1-2':
            $where[] = 'p.min_players <= 2 AND p.max_players >= 2';
            break;
        case '3-4':
            $where[] = 'p.min_players <= 4 AND p.max_players >= 3';
            break;
        case '5+':
            $where[] = 'p.max_players >= 5';
            break;
    }

    $sort = (string)($filters['sort'] ?? 'new');
    $orderBy = match ($sort) {
        'price_asc'  => 'p.price ASC, p.id DESC',
        'price_desc' => 'p.price DESC, p.id DESC',
        'title_asc'  => 'p.title ASC',
        default      => 'p.id DESC',
    };

    $sql = "
        SELECT p.id, p.category_id, p.title, p.description, p.price, p.image_path,
               p.stock, p.min_players, p.max_players, p.play_time_min,
               c.name AS category_name
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY {$orderBy}
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}