<?php
declare(strict_types=1);

require_once __DIR__ . '/discount_service.php';

/**
 * Валидирует параметры промокода перед сохранением в БД.
 *
 * @return array{ok: bool, error?: string, normalized?: array<string, mixed>}
 */
function validate_promo_payload(array $raw): array
{
    $code = strtoupper(trim((string)($raw['code'] ?? '')));
    if ($code === '' || !preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
        return [
            'ok'    => false,
            'error' => 'Код промокода должен содержать от 3 до 32 символов: латинские буквы (A-Z), цифры, _ или -.',
        ];
    }

    $discountType = trim((string)($raw['discount_type'] ?? ''));
    if (!in_array($discountType, ['percent', 'fixed'], true)) {
        return ['ok' => false, 'error' => 'Некорректный тип скидки промокода (процент или фиксированная сумма).'];
    }

    $valRaw = str_replace(',', '.', trim((string)($raw['discount_value'] ?? '')));
    if ($valRaw === '' || !is_numeric($valRaw)) {
        return ['ok' => false, 'error' => 'Укажите числовое значение скидки промокода.'];
    }
    $discountValue = round((float)$valRaw, 2);

    if ($discountType === 'percent') {
        if ($discountValue <= 0 || $discountValue > 90) {
            return ['ok' => false, 'error' => 'Процентная скидка по промокоду должна быть от 1% до 90%.'];
        }
    } elseif ($discountValue <= 0 || $discountValue > 999999.99) {
        return ['ok' => false, 'error' => 'Фиксированная скидка по промокоду должна быть больше 0 ₽.'];
    }

    $minRaw = str_replace(',', '.', trim((string)($raw['min_amount'] ?? '0')));
    if ($minRaw === '' || !is_numeric($minRaw)) {
        return ['ok' => false, 'error' => 'Минимальная сумма заказа должна быть числом.'];
    }
    $minAmount = round((float)$minRaw, 2);
    if ($minAmount < 0 || $minAmount > 9999999.99) {
        return ['ok' => false, 'error' => 'Некорректная минимальная сумма заказа для промокода.'];
    }

    $startsAt = normalize_discount_datetime((string)($raw['starts_at'] ?? ''));
    $endsAt = normalize_discount_datetime((string)($raw['ends_at'] ?? ''));

    if ($startsAt === false || $endsAt === false) {
        return ['ok' => false, 'error' => 'Некорректный формат даты и времени действия промокода.'];
    }

    $startTs = $startsAt !== null ? strtotime($startsAt) : null;
    $endTs = $endsAt !== null ? strtotime($endsAt) : null;

    if ($startTs !== null && $endTs !== null && $endTs <= $startTs) {
        return ['ok' => false, 'error' => 'Дата окончания промокода должна быть позже даты начала.'];
    }
    if ($endTs !== null && $endTs <= time()) {
        return ['ok' => false, 'error' => 'Дата окончания промокода не может быть в прошлом.'];
    }

    $isActive = !empty($raw['is_active']) ? 1 : 0;

    return [
        'ok' => true,
        'normalized' => [
            'code'           => $code,
            'discount_type'  => $discountType,
            'discount_value' => number_format($discountValue, 2, '.', ''),
            'min_amount'     => number_format($minAmount, 2, '.', ''),
            'starts_at'      => $startsAt,
            'ends_at'        => $endsAt,
            'is_active'      => $isActive,
        ],
    ];
}

/**
 * Ищет промокод в БД по коду (независимо от активности, чтобы дать понятный ответ).
 *
 * @return array<string, mixed>|null
 */
function find_promo_code_record(PDO $pdo, ?string $rawCode): ?array
{
    $code = strtoupper(trim((string)$rawCode));
    if ($code === '') {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM promo_codes WHERE code = :code LIMIT 1');
    $stmt->execute([':code' => $code]);
    $row = $stmt->fetch();

    return is_array($row) ? $row : null;
}

/**
 * Возвращает все промокоды для панели управления менеджера.
 *
 * @return array<int, array<string, mixed>>
 */
function fetch_all_promo_codes(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM promo_codes ORDER BY id DESC');
    return $stmt->fetchAll();
}

/**
 * Рассчитывает скидку от суммы корзины и скидку по промокоду из БД поверх суммы позиций.
 *
 * @return array{
 *   subtotal: float,
 *   threshold_discount: float,
 *   promo_discount: float,
 *   total_discount: float,
 *   final_total: float,
 *   applied_promo: ?string,
 *   promo_message: ?string,
 *   threshold_hint: string
 * }
 */
function calculate_cart_order_totals(PDO $pdo, float $itemsSubtotal, ?string $rawPromoCode = null): array
{
    $subtotal = max(0.0, round($itemsSubtotal, 2));

    $thresholdMin = 5000.0;
    $thresholdDiscount = 0.0;
    if ($subtotal >= $thresholdMin) {
        $thresholdDiscount = min(1500.0, round($subtotal * 0.05, 2));
    }

    $afterThreshold = max(0.0, round($subtotal - $thresholdDiscount, 2));
    $promoDiscount = 0.0;
    $appliedPromo = null;
    $promoMessage = null;

    $code = strtoupper(trim((string)$rawPromoCode));
    if ($code !== '') {
        $rule = find_promo_code_record($pdo, $code);
        if ($rule === null) {
            $promoMessage = 'Промокод «' . $code . '» не найден.';
        } elseif ((int)($rule['is_active'] ?? 0) !== 1) {
            $promoMessage = 'Промокод «' . $code . '» выключен.';
        } elseif (!empty($rule['starts_at']) && strtotime((string)$rule['starts_at']) > time()) {
            $promoMessage = 'Промокод «' . $code . '» начнёт действовать с ' . date('d.m.Y H:i', strtotime((string)$rule['starts_at'])) . '.';
        } elseif (!empty($rule['ends_at']) && strtotime((string)$rule['ends_at']) < time()) {
            $promoMessage = 'Срок действия промокода «' . $code . '» истёк.';
        } else {
            $minAmount = (float)($rule['min_amount'] ?? 0);
            if ($subtotal < $minAmount) {
                $promoMessage = sprintf(
                    'Промокод %s действует при сумме заказа от %s ₽.',
                    (string)$rule['code'],
                    number_format($minAmount, 0, '.', ' ')
                );
            } else {
                $val = (float)$rule['discount_value'];
                if ($rule['discount_type'] === 'percent') {
                    $promoDiscount = round($afterThreshold * (min(90.0, $val) / 100.0), 2);
                } else {
                    $promoDiscount = round($val, 2);
                }

                $maxPromoAllowed = max(0.0, round($afterThreshold - 1.0, 2));
                $promoDiscount = min($promoDiscount, $maxPromoAllowed);

                if ($promoDiscount > 0) {
                    $appliedPromo = (string)$rule['code'];
                    $promoMessage = 'Применён промокод ' . $appliedPromo . '.';
                }
            }
        }
    }

    $totalDiscount = round($thresholdDiscount + $promoDiscount, 2);
    $finalTotal = $subtotal > 0 ? max(1.0, round($subtotal - $totalDiscount, 2)) : 0.0;
    $totalDiscount = round($subtotal - $finalTotal, 2);

    $thresholdHint = $subtotal >= $thresholdMin
        ? 'Действует скидка 5% за заказ от 5 000 ₽.'
        : 'Добавьте товаров ещё на ' . number_format(max(0.0, round($thresholdMin - $subtotal, 2)), 2, '.', ' ') . ' ₽ для скидки 5% от суммы заказа.';

    return [
        'subtotal'           => $subtotal,
        'threshold_discount' => $thresholdDiscount,
        'promo_discount'     => $promoDiscount,
        'total_discount'     => $totalDiscount,
        'final_total'        => $finalTotal,
        'applied_promo'      => $appliedPromo,
        'promo_message'      => $promoMessage,
        'threshold_hint'     => $thresholdHint,
    ];
}
