<?php
declare(strict_types=1);

require_once __DIR__ . '/csrf.php';

/**
 * Сохраняет flash-уведомление ('success' или 'error') и (опционально) данные формы.
 * @param array<string, mixed> $oldInput
 */
function set_flash_message(string $type, string $text, array $oldInput = []): void
{
    ensure_session();
    $_SESSION['flash_message'] = [
        'type' => $type,
        'text' => $text,
    ];
    if ($oldInput !== []) {
        $_SESSION['flash_old'] = $oldInput;
    }
}

/**
 * Извлекает и удаляет flash-уведомление из сессии.
 * @return array{type: string, text: string}|null
 */
function pull_flash_message(): ?array
{
    ensure_session();
    if (empty($_SESSION['flash_message']) || !is_array($_SESSION['flash_message'])) {
        return null;
    }
    $msg = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
    return [
        'type' => (string)($msg['type'] ?? 'error'),
        'text' => (string)($msg['text'] ?? ''),
    ];
}

/**
 * Извлекает и удаляет сохранённые при ошибке поля формы.
 * @return array<string, mixed>
 */
function pull_flash_old(): array
{
    ensure_session();
    if (empty($_SESSION['flash_old']) || !is_array($_SESSION['flash_old'])) {
        return [];
    }
    $old = $_SESSION['flash_old'];
    unset($_SESSION['flash_old']);
    return $old;
}

/**
 * Рендерит стилизованный alert-баннер, если в сессии есть сообщение.
 */
function render_flash_alert(): string
{
    $flash = pull_flash_message();
    if ($flash === null || $flash['text'] === '') {
        return '';
    }

    $isSuccess = $flash['type'] === 'success';
    $class = $isSuccess ? 'alert alert-success' : 'alert alert-error';
    $title = $isSuccess ? 'Готово' : 'Не удалось выполнить действие';
    $safeText = htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8');

    return <<<HTML
<div class="{$class}" role="alert">
    <div class="alert-content">
        <strong class="alert-title">{$title}</strong>
        <p class="alert-text">{$safeText}</p>
    </div>
    <button type="button" class="alert-close" onclick="this.parentElement.remove()" aria-label="Закрыть">×</button>
</div>
HTML;
}