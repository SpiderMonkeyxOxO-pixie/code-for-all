<?php
// The HTML of the panel. Styles are in panel.css, browser behavior in panel.js.

const HISTORY_PAGE = 50;

/* ---------- Codes ---------- */

function show_panel(array $data, array $message = [], int $status = 200): void
{
    $line = '<script src="https://' . $_SERVER['HTTP_HOST'] . '/promo.php" async></script>';
    ob_start(); ?>
<div class="title">
  <h1>Live promo codes</h1>
  <p data-today></p>
</div>
<?= notice($message) ?>
<form method="post" action="./" data-editor>
  <input type="hidden" name="action" value="save">
  <div class="brands">
<?php foreach (GROUPS as $id => $group):
        $now = $data['codes'][$id] ?? null;
        $value = $message['entered'][$id] ?? $now['code'] ?? ''; ?>
    <section class="brand" data-brand="<?= esc($id) ?>">
      <div class="brand-head">
        <h2><?= esc($group['name']) ?></h2>
        <?php if ($now): ?><p class="fresh" data-fresh="<?= (int) $now['at'] ?>">Changed <?= show_time($now['at']) ?></p><?php endif ?>
      </div>
      <?php if ($now): ?>
      <div class="voucher">
        <div class="voucher-code"><span>Live now</span><strong><?= esc($now['code']) ?></strong></div>
        <button type="button" class="voucher-copy" data-copy="<?= esc($now['code']) ?>" aria-label="Copy <?= esc($now['code']) ?>">Copy</button>
      </div>
      <?php else: ?>
      <div class="voucher"><div class="voucher-code"><span>No code saved yet</span><strong>&ndash;</strong></div></div>
      <?php endif ?>
      <div class="field">
        <label for="<?= esc($id) ?>">New code</label>
        <button type="button" class="link" data-date-for="<?= esc($id) ?>" hidden></button>
        <input id="<?= esc($id) ?>" name="<?= esc($id) ?>" value="<?= esc($value) ?>" data-live="<?= esc($now['code'] ?? '') ?>" data-name="<?= esc($group['name']) ?>" maxlength="40" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false">
      </div>
      <h3>Sites</h3>
      <ul class="sites">
<?php foreach ($group['sites'] as $site): ?>
        <li><a href="https://<?= esc($site) ?>/" target="_blank" rel="noopener"><?= esc($site) ?></a><span data-site="<?= esc($site) ?>"></span></li>
<?php endforeach ?>
      </ul>
    </section>
<?php endforeach ?>
  </div>
  <div class="connect" data-connect hidden>
    <p><b>Sites marked "Not connected" still show an old code.</b> Add this line to their <code>index.html</code>, just above <code>&lt;/body&gt;</code>:</p>
    <div class="snippet"><code><?= esc($line) ?></code><button type="button" class="secondary" data-copy="<?= esc($line) ?>">Copy line</button></div>
  </div>
  <div class="savebar">
    <p data-summary aria-live="polite"></p>
    <button type="button" class="secondary" data-discard hidden>Discard</button>
    <button data-save>Save</button>
  </div>
</form>
<?php $rows = history_rows($data);
    if ($rows): ?>
<div class="title recent"><h2>Recent changes</h2><a href="./?page=history">See all history</a></div>
<?= history_list(array_slice($rows, 0, 5)) ?>
<?php endif;
    page('Promo codes', ob_get_clean(), $status, 'codes');
}

/* ---------- History ---------- */

// Adds to each entry when it was replaced (null while it is still live).
function history_rows(array $data): array
{
    $rows = [];
    $next = [];
    foreach ($data['history'] as $h) {
        $h['until'] = $next[$h['group']] ?? null;
        $next[$h['group']] = $h['at'];
        $rows[] = $h;
    }
    return $rows;
}

function show_history(array $data, string $brand, string $search, int $show): void
{
    $brand = isset(GROUPS[$brand]) ? $brand : '';
    $show = max(HISTORY_PAGE, min($show, HISTORY_LIMIT));
    $all = history_rows($data);
    $rows = array_values(array_filter($all, function ($h) use ($brand, $search) {
        return ($brand === '' || $h['group'] === $brand) && ($search === '' || stripos($h['code'], $search) !== false);
    }));
    $url = function (array $change) use ($brand, $search) {
        return './?' . http_build_query(array_filter($change + ['page' => 'history', 'brand' => $brand, 'q' => $search], 'strlen'));
    };
    ob_start(); ?>
<div class="title">
  <h1>History</h1>
  <p><?= count($rows) ?> <?= count($rows) === 1 ? 'code' : 'codes' ?></p>
</div>
<div class="filters">
  <nav aria-label="Brand">
    <a href="<?= esc($url(['brand' => ''])) ?>"<?= $brand === '' ? ' aria-current="true"' : '' ?>>All</a>
<?php foreach (GROUPS as $id => $group): ?>
    <a href="<?= esc($url(['brand' => $id])) ?>"<?= $brand === $id ? ' aria-current="true"' : '' ?>><?= esc($group['name']) ?></a>
<?php endforeach ?>
  </nav>
  <form method="get" action="./" role="search">
    <input type="hidden" name="page" value="history">
    <?php if ($brand !== ''): ?><input type="hidden" name="brand" value="<?= esc($brand) ?>"><?php endif ?>
    <input type="search" name="q" value="<?= esc($search) ?>" placeholder="Search codes" aria-label="Search codes" autocomplete="off">
    <button class="secondary">Search</button>
  </form>
</div>
<?php if ($rows): ?>
<?= history_list(array_slice($rows, 0, $show), true) ?>
<?php if (count($rows) > $show): ?><p class="more"><a href="<?= esc($url(['show' => (string) ($show + HISTORY_PAGE)])) ?>">Show older codes</a></p><?php endif ?>
<?php elseif ($all): ?>
<div class="empty"><p>No codes match.</p><p><a href="./?page=history">Show all history</a></p></div>
<?php else: ?>
<div class="empty"><p>Every code you save is listed here.</p><p><a href="./">Enter the first code</a></p></div>
<?php endif;
    page('History', ob_get_clean(), 200, 'history');
}

function history_list(array $rows, bool $byDay = false): string
{
    ob_start(); ?>
<ol class="history"<?= $byDay ? ' data-by-day' : '' ?>>
<?php foreach ($rows as $h):
        $live = $h['until'] === null; ?>
  <li data-brand="<?= esc($h['group']) ?>" data-at="<?= (int) $h['at'] ?>">
    <span class="history-code"><strong><?= esc($h['code']) ?></strong><small><?= esc(GROUPS[$h['group']]['name'] ?? $h['group']) ?></small></span>
    <span class="history-time"><?= show_time($h['at'], $byDay ? 'time' : 'full') ?><small><?= $live ? '<b class="live">Live now</b>' : 'Live for ' . duration($h['until'] - $h['at']) ?></small></span>
    <span class="history-actions">
      <button type="button" class="link" data-copy="<?= esc($h['code']) ?>" aria-label="Copy <?= esc($h['code']) ?>">Copy</button>
      <?php if (!$live && isset(GROUPS[$h['group']])): ?><a href="./?<?= esc(http_build_query(['use' => $h['group'], 'code' => $h['code']])) ?>" aria-label="Use <?= esc($h['code']) ?> again">Use again</a><?php endif ?>
    </span>
  </li>
<?php endforeach ?>
</ol>
<?php return ob_get_clean();
}

function duration(int $seconds): string
{
    if ($seconds < 60) {
        return 'under a minute';
    }
    foreach ([[86400, 'day'], [3600, 'hour'], [60, 'minute']] as [$size, $unit]) {
        if ($seconds >= $size) {
            $n = intdiv($seconds, $size);
            return $n . ' ' . $unit . ($n === 1 ? '' : 's');
        }
    }
}

/* ---------- Settings ---------- */

function show_settings(array $message = [], int $status = 200): void
{
    ob_start(); ?>
<div class="title"><h1>Settings</h1></div>
<?= notice($message) ?>
<form method="post" action="./?page=settings" class="card narrow">
  <h2>Change password</h2>
  <p>Every other device will be signed out.</p>
  <input type="hidden" name="action" value="password">
  <?= password_field('password', 'Current password', 'current-password') ?>
  <?= password_field('new', 'New password (at least ' . MIN_PASSWORD . ' characters)', 'new-password') ?>
  <?= password_field('repeat', 'Repeat the new password', 'new-password') ?>
  <button>Change password</button>
</form>
<?php page('Settings', ob_get_clean(), $status, 'settings');
}

/* ---------- Sign-in ---------- */

function show_login(string $error = '', int $status = 200): void
{
    page('Sign in', '<form method="post" action="./" class="card gate"><h1>Promo codes</h1>' . notice(['error' => $error])
        . '<input type="hidden" name="action" value="login">'
        . password_field('password', 'Password', 'current-password', true)
        . '<button>Sign in</button></form>', $status);
}

function show_setup(string $error = '', int $status = 200): void
{
    page('Choose a password', '<form method="post" action="./" class="card gate"><h1>Choose the panel password</h1>' . notice(['error' => $error])
        . '<input type="hidden" name="action" value="setup">'
        . password_field('password', 'Password (at least ' . MIN_PASSWORD . ' characters)', 'new-password', true)
        . password_field('repeat', 'Repeat the password', 'new-password')
        . '<button>Set password</button></form>', $status);
}

function password_field(string $name, string $label, string $autocomplete, bool $focus = false): string
{
    return '<div class="field"><label for="' . $name . '">' . esc($label) . '</label>'
        . '<button type="button" class="link" data-reveal="' . $name . '" hidden>Show</button>'
        . '<input id="' . $name . '" name="' . $name . '" type="password" maxlength="72" autocomplete="' . $autocomplete . '" required' . ($focus ? ' autofocus' : '') . '></div>';
}

/* ---------- Shared ---------- */

function notice(array $message): string
{
    if (($message['error'] ?? '') !== '') {
        return '<p class="error" role="alert">' . esc($message['error']) . '</p>';
    }
    return isset($message['ok']) ? '<p class="ok" role="status">' . esc($message['ok']) . '</p>' : '';
}

function page(string $title, string $body, int $status = 200, string $current = ''): void
{
    $nonce = bin2hex(random_bytes(16));
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    $links = ['codes' => ['./', 'Codes'], 'history' => ['./?page=history', 'History'], 'settings' => ['./?page=settings', 'Settings']];
    // The CSS and JS are placed in the page so that no cache can serve an old version.
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= esc($title) ?></title>
<style nonce="<?= $nonce ?>"><?= file_get_contents(__DIR__ . '/panel.css') ?></style>
</head>
<body>
<?php if ($current !== ''): ?>
<header class="top">
  <nav aria-label="Main">
<?php foreach ($links as $id => [$href, $label]): ?>
    <a href="<?= $href ?>"<?= $id === $current ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach ?>
  </nav>
  <form method="post" action="./"><button class="link" name="action" value="logout">Sign out</button></form>
</header>
<?php endif ?>
<main>
<?= $body ?>
</main>
<script nonce="<?= $nonce ?>"><?= file_get_contents(__DIR__ . '/panel.js') ?></script>
</body>
</html>
<?php
}

function esc(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// Shown in UTC until panel.js changes it to the reader's own time zone.
function show_time(int $at, string $format = 'full'): string
{
    return '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $at) . '" data-format="' . $format . '">' . gmdate('Y-m-d H:i', $at) . ' UTC</time>';
}
