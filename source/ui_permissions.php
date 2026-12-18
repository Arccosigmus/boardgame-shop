<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/cart_service.php';
require_once __DIR__ . '/image_upload.php';

/**
 * Рендерит навигацию в шапке.
 * В шапке только основные разделы, ссылка с именем пользователя на account.php,
 * кнопка «Админка» для manager/admin и подтверждение выхода.
 */
function render_header_nav(PDO $pdo, string $activePage = 'index'): void
{
    $user = current_user($pdo);
    $canStaffPanel = can_edit_catalog($pdo) || can_manage_users($pdo);
    $cartQty = cart_total_qty();
    ?>
    <nav class="nav-links">
        <a href="index.php" class="nav-link<?= $activePage === 'index' ? ' active' : '' ?>">Витрина</a>
        <a href="index.php#catalog" class="nav-link">Каталог</a>

        <a href="cart.php" class="nav-link<?= $activePage === 'cart' ? ' active' : '' ?>">
            Корзина<?= $cartQty > 0 ? ' (' . $cartQty . ')' : '' ?>
        </a>

        <?php if ($user !== null): ?>
            <a href="my_orders.php" class="nav-link<?= $activePage === 'orders' ? ' active' : '' ?>">Мои заказы</a>

            <?php if ($canStaffPanel): ?>
                <a href="staff.php" class="btn btn-primary btn-sm<?= $activePage === 'staff' ? ' active' : '' ?>">
                    Админка
                </a>
            <?php endif; ?>

            <a
                href="account.php"
                class="nav-link nav-link--account<?= $activePage === 'account' ? ' active' : '' ?>"
                title="Открыть личный кабинет"
            >
                <span><?= e((string)$user['username']) ?></span>
                <span class="nav-link__role">
                    (<?= e((string)$user['role']) ?>)
                </span>
            </a>

            <form
                method="POST"
                action="logout.php"
                class="inline-form"
                onsubmit="return confirm('Вы действительно хотите выйти из аккаунта?');"
            >
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-ghost btn-sm">Выйти</button>
            </form>
        <?php else: ?>
            <a href="login.php" class="btn btn-ghost btn-sm">Войти</a>
            <a href="register.php" class="btn btn-primary btn-sm">Регистрация</a>
        <?php endif; ?>
    </nav>
    <?php
}

/**
 * Рендерит кнопки действий в карточке игры на витрине.
 * @param array<string, mixed> $game
 */
function render_game_card_actions(PDO $pdo, array $game): void
{
    $gameId = (int) ($game['id'] ?? 0);
    $stock = (int) ($game['stock'] ?? 0);
    ?>
    <div class="card-actions-group">
        <?php if ($stock > 0): ?>
            <form method="POST" action="cart_action.php" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="product_id" value="<?= $gameId ?>">
                <input type="hidden" name="qty" value="1">
                <input type="hidden" name="redirect" value="index.php#catalog">
                <button type="submit" name="add" class="btn btn-primary btn-sm">В корзину</button>
            </form>
        <?php else: ?>
            <span class="btn btn-ghost btn-sm btn--disabled">Нет в наличии</span>
        <?php endif; ?>

        <?php if (can_edit_catalog($pdo)): ?>
            <a href="edit.php?id=<?= $gameId ?>" class="btn btn-ghost btn-sm">Изм.</a>
            <form method="POST" action="action.php" onsubmit="return confirm('Удалить игру вместе с обложкой?');">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $gameId ?>">
                <button type="submit" name="delete" class="btn btn-danger btn-sm">×</button>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

if (!function_exists('cart_total_qty')) {
    function cart_total_qty(): int
    {
        ensure_session();
        $cart = $_SESSION['cart'] ?? [];
        if (!is_array($cart)) {
            return 0;
        }
        $total = 0;
        foreach ($cart as $qty) {
            if (is_int($qty) || (is_string($qty) && ctype_digit($qty))) {
                $total += (int) $qty;
            }
        }
        return $total;
    }
}

/**
 * Кнопки действий в таблице управления каталогом (manage.php).
 */
function render_manage_row_actions(PDO $pdo, int $gameId): void
{
    if (!can_edit_catalog($pdo)) {
        return;
    }
    ?>
    <div class="row-actions--compact">
        <a href="edit.php?id=<?= $gameId ?>" class="btn btn-ghost btn-sm">Изменить</a>
        <form method="POST" action="action.php" onsubmit="return confirm('Удалить игру?');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $gameId ?>">
            <button type="submit" name="delete" class="btn btn-danger btn-sm">Удалить</button>
        </form>
    </div>
    <?php
}
