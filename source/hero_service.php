<?php
declare(strict_types=1);

function fetch_hero_stats(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) AS disabled
        FROM hero_slides
    ");
    $row = $stmt->fetch();

    if (!is_array($row)) {
        return ['total' => 0, 'active' => 0, 'disabled' => 0];
    }

    return [
        'total'    => (int)($row['total'] ?? 0),
        'active'   => (int)($row['active'] ?? 0),
        'disabled' => (int)($row['disabled'] ?? 0),
    ];
}

function fetch_all_hero_slides(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT *
        FROM hero_slides
        ORDER BY sort_order ASC, id ASC
    ");
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

function fetch_active_hero_slides(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT *
        FROM hero_slides
        WHERE is_active = 1
          AND (starts_at IS NULL OR starts_at <= NOW())
          AND (ends_at IS NULL OR ends_at >= NOW())
        ORDER BY sort_order ASC, id ASC
    ");
    $rows = $stmt->fetchAll();
    return is_array($rows) ? $rows : [];
}

function find_hero_slide(PDO $pdo, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT * FROM hero_slides WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

function hero_gradient_presets(): array
{
    return [
        'club-amber'   => [
            'label' => 'Клубный янтарь (тёплый градиент)',
            'css'   => 'linear-gradient(135deg, #3b2618 0%, #7a4926 55%, #b6763a 100%)',
            'theme' => 'light',
        ],
        'forest-table' => [
            'label' => 'Сукно настольного стола',
            'css'   => 'linear-gradient(135deg, #1b3028 0%, #2d5243 60%, #4b7462 100%)',
            'theme' => 'light',
        ],
        'slate-promo'  => [
            'label' => 'Вечерний сланец (акции)',
            'css'   => 'linear-gradient(135deg, #1f242d 0%, #374151 55%, #7c3f28 100%)',
            'theme' => 'light',
        ],
        'parchment'    => [
            'label' => 'Светлый пергамент',
            'css'   => 'linear-gradient(135deg, #f3eadb 0%, #e6d5bc 100%)',
            'theme' => 'dark',
        ],
    ];
}

function sanitize_hero_url(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }

    if (preg_match('/^(javascript|data|vbscript):/i', $url)) {
        return '';
    }

    if (str_starts_with($url, '#') || str_starts_with($url, '/')) {
        return $url;
    }

    if (preg_match('/^[a-zA-Z0-9._\-\/\?=&%#]+$/', $url)) {
        return $url;
    }

    $parts = parse_url($url);
    if (is_array($parts) && isset($parts['scheme'])) {
        $scheme = strtolower((string)$parts['scheme']);
        if ($scheme === 'http' || $scheme === 'https') {
            return $url;
        }
    }

    return '';
}

function parse_nullable_datetime(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '') {
        return null;
    }

    $normalized = str_replace('T', ' ', $raw);
    $dt = date_create($normalized);
    if ($dt === false) {
        return null;
    }

    return $dt->format('Y-m-d H:i:s');
}

function upload_hero_image(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Не удалось загрузить изображение 16:9.'];
    }

    $maxBytes = 4 * 1024 * 1024;
    if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'Размер изображения не должен превышать 4 МБ.'];
    }

    $tmpName = (string)($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'error' => 'Некорректный загруженный файл.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmpName);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Допускаются только JPG, PNG или WEBP.'];
    }

    $dir = __DIR__ . '/../public/uploads/hero';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Не удалось создать директорию uploads/hero.'];
    }

    $filename = 'hero-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $targetPath = $dir . '/' . $filename;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        return ['ok' => false, 'error' => 'Ошибка сохранения изображения на диск.'];
    }

    return ['ok' => true, 'path' => 'uploads/hero/' . $filename];
}

function delete_hero_image_file(?string $relativePath): void
{
    if (!is_string($relativePath) || !str_starts_with($relativePath, 'uploads/hero/')) {
        return;
    }

    $fullPath = realpath(__DIR__ . '/../public/' . $relativePath);
    $baseDir = realpath(__DIR__ . '/../public/uploads/hero');

    if ($fullPath !== false && $baseDir !== false && str_starts_with($fullPath, $baseDir . '/')) {
        @unlink($fullPath);
    }
}

function save_hero_slide(PDO $pdo, array $input, array $files, ?int $existingId = null): array
{
    $existing = $existingId ? find_hero_slide($pdo, $existingId) : null;
    if ($existingId !== null && $existing === null) {
        return ['ok' => false, 'error' => 'Слайд не найден.'];
    }

    $eyebrow = mb_substr(trim((string)($input['eyebrow'] ?? '')), 0, 120);
    $title = mb_substr(trim((string)($input['title'] ?? '')), 0, 180);
    $subtitle = mb_substr(trim((string)($input['subtitle'] ?? '')), 0, 400);
    $badge = mb_substr(trim((string)($input['badge'] ?? '')), 0, 60);
    $btnLabel = mb_substr(trim((string)($input['btn_label'] ?? '')), 0, 80);
    $btnUrl = sanitize_hero_url((string)($input['btn_url'] ?? ''));
    $secondaryLabel = mb_substr(trim((string)($input['secondary_label'] ?? '')), 0, 80);
    $secondaryUrl = sanitize_hero_url((string)($input['secondary_url'] ?? ''));

    if ($title === '') {
        return ['ok' => false, 'error' => 'Укажите заголовок мини-странички.'];
    }

    $bgType = (string)($input['bg_type'] ?? 'color');
    if (!in_array($bgType, ['color', 'gradient', 'image'], true)) {
        $bgType = 'color';
    }

    $textTheme = (string)($input['text_theme'] ?? 'light');
    if (!in_array($textTheme, ['light', 'dark'], true)) {
        $textTheme = 'light';
    }

    $sortOrder = (int)($input['sort_order'] ?? 0);
    $isActive = !empty($input['is_active']) ? 1 : 0;
    $startsAt = parse_nullable_datetime((string)($input['starts_at'] ?? ''));
    $endsAt = parse_nullable_datetime((string)($input['ends_at'] ?? ''));

    $bgValue = '';
    if ($bgType === 'color') {
        $hex = trim((string)($input['bg_color'] ?? '#2b241f'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
            return ['ok' => false, 'error' => 'Цвет фона должен быть в формате #RRGGBB.'];
        }
        $bgValue = strtolower($hex);
    } elseif ($bgType === 'gradient') {
        $presetKey = (string)($input['bg_gradient_preset'] ?? 'club-amber');
        $presets = hero_gradient_presets();
        $bgValue = $presets[$presetKey]['css'] ?? $presets['club-amber']['css'];
    } else {
        $uploaded = $files['bg_image'] ?? null;
        if (is_array($uploaded) && (int)($uploaded['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $res = upload_hero_image($uploaded);
            if (!$res['ok']) {
                return $res;
            }
            $bgValue = $res['path'];
            if ($existing && ($existing['bg_type'] ?? '') === 'image') {
                delete_hero_image_file((string)($existing['bg_value'] ?? ''));
            }
        } elseif ($existing && ($existing['bg_type'] ?? '') === 'image' && !empty($existing['bg_value'])) {
            $bgValue = (string)$existing['bg_value'];
        } else {
            return ['ok' => false, 'error' => 'Для фона «Картинка 16:9» загрузите файл изображения.'];
        }
    }

    if ($existing) {
        $stmt = $pdo->prepare("
            UPDATE hero_slides
            SET eyebrow = :eyebrow,
                title = :title,
                subtitle = :subtitle,
                badge = :badge,
                btn_label = :btn_label,
                btn_url = :btn_url,
                secondary_label = :secondary_label,
                secondary_url = :secondary_url,
                bg_type = :bg_type,
                bg_value = :bg_value,
                text_theme = :text_theme,
                sort_order = :sort_order,
                is_active = :is_active,
                starts_at = :starts_at,
                ends_at = :ends_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':id'              => $existingId,
            ':eyebrow'         => $eyebrow,
            ':title'           => $title,
            ':subtitle'        => $subtitle,
            ':badge'           => $badge,
            ':btn_label'       => $btnLabel,
            ':btn_url'         => $btnUrl,
            ':secondary_label' => $secondaryLabel,
            ':secondary_url'   => $secondaryUrl,
            ':bg_type'         => $bgType,
            ':bg_value'        => $bgValue,
            ':text_theme'      => $textTheme,
            ':sort_order'      => $sortOrder,
            ':is_active'       => $isActive,
            ':starts_at'       => $startsAt,
            ':ends_at'         => $endsAt,
        ]);

        return ['ok' => true, 'message' => 'Мини-страничка обновлена.'];
    }

    $stmt = $pdo->prepare("
        INSERT INTO hero_slides (
            eyebrow, title, subtitle, badge,
            btn_label, btn_url, secondary_label, secondary_url,
            bg_type, bg_value, text_theme, sort_order, is_active, starts_at, ends_at
        ) VALUES (
            :eyebrow, :title, :subtitle, :badge,
            :btn_label, :btn_url, :secondary_label, :secondary_url,
            :bg_type, :bg_value, :text_theme, :sort_order, :is_active, :starts_at, :ends_at
        )
    ");
    $stmt->execute([
        ':eyebrow'         => $eyebrow,
        ':title'           => $title,
        ':subtitle'        => $subtitle,
        ':badge'           => $badge,
        ':btn_label'       => $btnLabel,
        ':btn_url'         => $btnUrl,
        ':secondary_label' => $secondaryLabel,
        ':secondary_url'   => $secondaryUrl,
        ':bg_type'         => $bgType,
        ':bg_value'        => $bgValue,
        ':text_theme'      => $textTheme,
        ':sort_order'      => $sortOrder,
        ':is_active'       => $isActive,
        ':starts_at'       => $startsAt,
        ':ends_at'         => $endsAt,
    ]);

    return ['ok' => true, 'message' => 'Мини-страничка добавлена.'];
}

function toggle_hero_slide(PDO $pdo, int $id): bool
{
    $slide = find_hero_slide($pdo, $id);
    if (!$slide) {
        return false;
    }

    $next = ((int)$slide['is_active'] === 1) ? 0 : 1;
    $stmt = $pdo->prepare("UPDATE hero_slides SET is_active = :active WHERE id = :id");
    $stmt->execute([':active' => $next, ':id' => $id]);
    return true;
}

function delete_hero_slide(PDO $pdo, int $id): bool
{
    $slide = find_hero_slide($pdo, $id);
    if (!$slide) {
        return false;
    }

    $stmt = $pdo->prepare("DELETE FROM hero_slides WHERE id = :id");
    $stmt->execute([':id' => $id]);

    if (($slide['bg_type'] ?? '') === 'image') {
        delete_hero_image_file((string)($slide['bg_value'] ?? ''));
    }

    return true;
}

function hero_slide_style_attr(array $slide): string
{
    $type = (string)($slide['bg_type'] ?? 'color');
    $val = (string)($slide['bg_value'] ?? '#2b241f');

    if ($type === 'image') {
        $url = game_image_url($val, '');
        return '--hero-bg-image: url("' . e($url) . '");';
    }

    if ($type === 'gradient') {
        return '--hero-bg-layer: ' . e($val) . ';';
    }

    return '--hero-bg-layer: ' . e($val) . ';';
}
