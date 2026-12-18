<?php
declare(strict_types=1);

/**
 * Валидирует параметры скидки перед сохранением (защита от некорректных значений).
 *
 * @return array{ok: bool, error?: string, normalized?: array<string, mixed>}
 */
function validate_discount_payload(array $raw): array
{
    $scopeType = trim((string)($raw['scope_type'] ?? ''));
    if (!in_array($scopeType, ['product', 'category'], true)) {
        return ['ok' => false, 'error' => 'Укажите область действия скидки: товар или категория.'];
    }

    $productId = isset($raw['product_id']) && $raw['product_id'] !== '' ? (int)$raw['product_id'] : null;
    $categoryId = isset($raw['category_id']) && $raw['category_id'] !== '' ? (int)$raw['category_id'] : null;

    if ($scopeType === 'product') {
        if ($productId === null || $productId <= 0) {
            return ['ok' => false, 'error' => 'Выберите настольную игру для персональной скидки.'];
        }
        $categoryId = null;
    } else {
        if ($categoryId === null || $categoryId <= 0) {
            return ['ok' => false, 'error' => 'Выберите категорию игр для скидки.'];
        }
        $productId = null;
    }

    $discountType = trim((string)($raw['discount_type'] ?? ''));
    if (!in_array($discountType, ['percent', 'fixed'], true)) {
        return ['ok' => false, 'error' => 'Некорректный тип скидки (допустимы процент или фиксированная сумма).'];
    }

    $valueRaw = str_replace(',', '.', trim((string)($raw['discount_value'] ?? '')));
    if ($valueRaw === '' || !is_numeric($valueRaw)) {
        return ['ok' => false, 'error' => 'Укажите числовое значение скидки.'];
    }
    $discountValue = round((float)$valueRaw, 2);

    if ($discountType === 'percent') {
        if ($discountValue <= 0 || $discountValue > 90) {
            return ['ok' => false, 'error' => 'Процентная скидка должна быть в диапазоне от 1% до 90%.'];
        }
    } else {
        if ($discountValue <= 0 || $discountValue > 999999.99) {
            return ['ok' => false, 'error' => 'Фиксированная скидка должна быть в пределах от 0.01 ₽ до 999 999.99 ₽.'];
        }
    }

    $startsAt = normalize_discount_datetime((string)($raw['starts_at'] ?? ''));
    $endsAt = normalize_discount_datetime((string)($raw['ends_at'] ?? ''));

    if ($startsAt === false || $endsAt === false) {
        return ['ok' => false, 'error' => 'Некорректный формат даты и времени действия скидки.'];
    }

    $startTs = $startsAt !== null ? strtotime($startsAt) : null;
    $endTs = $endsAt !== null ? strtotime($endsAt) : null;

    if ($startTs !== null && $endTs !== null && $endTs <= $startTs) {
        return ['ok' => false, 'error' => 'Дата окончания акции должна быть позже даты начала.'];
    }

    if ($endTs !== null && $endTs <= time()) {
        return ['ok' => false, 'error' => 'Дата окончания скидки не может быть в прошлом.'];
    }

    $isActive = !empty($raw['is_active']) ? 1 : 0;

    return [
        'ok' => true,
        'normalized' => [
            'scope_type'     => $scopeType,
            'product_id'     => $productId,
            'category_id'    => $categoryId,
            'discount_type'  => $discountType,
            'discount_value' => number_format($discountValue, 2, '.', ''),
            'starts_at'      => $startsAt,
            'ends_at'        => $endsAt,
            'is_active'      => $isActive,
        ],
    ];
}

/**
 * Приводит строку из <input type="datetime-local"> к формату MySQL DATETIME или null.
 *
 * @return string|null|false
 */
function normalize_discount_datetime(string $value): string|null|false
{
    $trimmed = trim($value);
    if ($trimmed === '') {
        return null;
    }

    $ts = strtotime($trimmed);
    if ($ts === false) {
        return false;
    }

    return date('Y-m-d H:i:s', $ts);
}

/**
 * Загружает все действующие в текущий момент скидки из БД.
 *
 * @return array{by_product: array<int, array<int, array<string, mixed>>>, by_category: array<int, array<int, array<string, mixed>>>}
 */
function fetch_active_discounts_map(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT id, scope_type, product_id, category_id, discount_type, discount_value, starts_at, ends_at
        FROM discounts
        WHERE is_active = 1
          AND (starts_at IS NULL OR starts_at <= NOW())
          AND (ends_at IS NULL OR ends_at >= NOW())
        ORDER BY id DESC
    ");

    $byProduct = [];
    $byCategory = [];

    foreach ($stmt->fetchAll() as $row) {
        if ($row['scope_type'] === 'product' && $row['product_id'] !== null) {
            $byProduct[(int)$row['product_id']][] = $row;
        } elseif ($row['scope_type'] === 'category' && $row['category_id'] !== null) {
            $byCategory[(int)$row['category_id']][] = $row;
        }
    }

    return [
        'by_product'  => $byProduct,
        'by_category' => $byCategory,
    ];
}

/**
 * Вычисляет итоговую цену товара с учётом активных скидок на товар и его категорию.
 * При пересечении выбирается максимальная выгода (при равенстве — приоритет у скидки товара).
 *
 * @return array{
 *   has_discount: bool,
 *   base_price: float,
 *   final_price: float,
 *   saved_amount: float,
 *   badge_text: string,
 *   ends_at: ?string,
 *   ends_at_formatted: ?string,
 *   discount_id: ?int,
 *   scope_type: ?string
 * }
 */
function resolve_product_pricing(array $product, array $discountsMap): array
{
    $basePrice = round((float)($product['price'] ?? 0), 2);
    $productId = (int)($product['id'] ?? 0);
    $categoryId = isset($product['category_id']) ? (int)$product['category_id'] : 0;

    $candidates = [];
    foreach ($discountsMap['by_product'][$productId] ?? [] as $rule) {
        $candidates[] = $rule;
    }
    foreach ($discountsMap['by_category'][$categoryId] ?? [] as $rule) {
        $candidates[] = $rule;
    }

    $best = null;

    foreach ($candidates as $rule) {
        $type = (string)$rule['discount_type'];
        $val = (float)$rule['discount_value'];

        if ($basePrice <= 1.0 || $val <= 0) {
            continue;
        }

        if ($type === 'percent') {
            $effectivePercent = min(90.0, $val);
            $rawFinal = round($basePrice * (1 - $effectivePercent / 100), 2);
            $finalPrice = max(1.00, $rawFinal);
            $badgeText = '-' . rtrim(rtrim(number_format($effectivePercent, 2, '.', ''), '0'), '.') . '%';
        } else {
            // Защита: фиксированная скидка не может опустить цену ниже 1 ₽
            $maxAllowed = max(0.0, round($basePrice - 1.00, 2));
            $appliedFixed = min($val, $maxAllowed);
            if ($appliedFixed <= 0) {
                continue;
            }
            $finalPrice = round($basePrice - $appliedFixed, 2);
            $badgeText = '-' . number_format($appliedFixed, 0, '.', ' ') . ' ₽';
        }

        $savedAmount = round($basePrice - $finalPrice, 2);
        if ($savedAmount <= 0) {
            continue;
        }

        $isProductScope = ($rule['scope_type'] === 'product');

        if (
            $best === null ||
            $finalPrice < $best['final_price'] ||
            ($finalPrice === $best['final_price'] && $isProductScope && $best['scope_type'] !== 'product')
        ) {
            $endsAt = $rule['ends_at'] !== null ? (string)$rule['ends_at'] : null;
            $best = [
                'has_discount'      => true,
                'base_price'        => $basePrice,
                'final_price'       => $finalPrice,
                'saved_amount'      => $savedAmount,
                'badge_text'        => $badgeText,
                'ends_at'           => $endsAt,
                'ends_at_formatted' => $endsAt !== null ? date('d.m.Y H:i', strtotime($endsAt)) : null,
                'discount_id'       => (int)$rule['id'],
                'scope_type'        => (string)$rule['scope_type'],
            ];
        }
    }

    if ($best !== null) {
        return $best;
    }

    return [
        'has_discount'      => false,
        'base_price'        => $basePrice,
        'final_price'       => $basePrice,
        'saved_amount'      => 0.0,
        'badge_text'        => '',
        'ends_at'           => null,
        'ends_at_formatted' => null,
        'discount_id'       => null,
        'scope_type'        => null,
    ];
}
