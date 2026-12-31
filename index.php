<?php
// Promo code panel. See common.php for the list of sites.
require __DIR__ . '/common.php';

const SESSION_DAYS = 30;
const MIN_PASSWORD = 10;
const MAX_FAILED_LOGINS = 10;
const LOCK_MINUTES = 15;

try {
    handle_request();
} catch (Throwable $e) {
    error_log('promo panel: ' . $e->getMessage());
    page('Error', '<h1>Something went wrong</h1><p>' . esc($e->getMessage()) . '.</p><p>In aaPanel, check that this folder and its files belong to the user <b>www</b>.</p><p><a href="./">Back to the panel</a></p>', 500);
}

function handle_request(): void
{
    $data = read_data();
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $action = $post ? field('action') : '';

    if ($post && !same_origin()) {
        page('Blocked', '<h1>Request blocked</h1><p><a href="./">Open the panel</a></p>', 403);
        return;
    }

    if ($data['password'] === null) {
        $action === 'setup' ? setup() : show_setup();
        return;
    }
    if ($action === 'login') {
        login();
        return;
    }
    if (!signed_in($data)) {
        $post ? show_login('You were signed out. Sign in and save again.', 401) : show_login();
        return;
    }
    if ($action === 'save') {
        save();
    } elseif ($action === 'logout') {
        set_session('', 1);
        redirect('./');
    } else {
        show_panel($data, isset($_GET['saved']) ? ['ok' => 'Saved. The sites now show the new code.'] : []);
    }
}

/* ---------- Codes ---------- */

function save(): void
{
    $entered = [];
    foreach (GROUPS as $id => $group) {
        $entered[$id] = trim(field($id));
    }

    $result = update_data(function (array &$data) use ($entered) {
        $changes = [];
        $errors = [];
        foreach (GROUPS as $id => $group) {
            $code = $entered[$id];
            if ($code === ($data['codes'][$id]['code'] ?? '')) {
                continue;
            }
            if ($code === '') {
                $errors[] = $group['name'] . ": the code can't be empty.";
            } elseif (!preg_match('/^[\x21-\x7e]{1,40}$/D', $code)) {
                $errors[] = $group['name'] . ': use up to 40 letters, numbers or symbols, without spaces.';
            } else {
                $changes[$id] = $code;
            }
        }
        if ($errors) {
            return ['error' => 'Nothing was saved. ' . implode(' ', $errors), 'entered' => $entered];
        }
        foreach ($changes as $id => $code) {
            $data['codes'][$id] = ['code' => $code, 'at' => time()];
            array_unshift($data['history'], ['group' => $id, 'code' => $code, 'at' => time()]);
        }
        $data['history'] = array_slice($data['history'], 0, 10);
        return $changes ? ['saved' => true] : ['ok' => 'No changes to save.'];
    });

    if (isset($result['saved'])) {
        redirect('./?saved');
        return;
    }
    show_panel(read_data(), $result, isset($result['error']) ? 400 : 200);
}

/* ---------- Sign-in ---------- */

function setup(): void
{
    $password = field('password');
    if (strlen($password) < MIN_PASSWORD) {
        show_setup('Use at least ' . MIN_PASSWORD . ' characters.', 400);
        return;
    }
    if ($password !== field('repeat')) {
        show_setup("The two passwords don't match.", 400);
        return;
    }
    $data = update_data(function (array &$data) use ($password) {
        if ($data['password'] !== null) {
            return null; // Someone else finished the setup first.
        }
        $data['password'] = password_hash($password, PASSWORD_BCRYPT);
        $data['secret'] = bin2hex(random_bytes(32));
        return $data;
    });
    if ($data === null) {
        show_login('A password was already set.', 409);
        return;
    }
    start_session($data);
}

function login(): void
{
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'];
    $password = field('password');

    $result = update_data(function (array &$data) use ($ip, $password) {
        $since = time() - LOCK_MINUTES * 60;
        $data['failed'] = array_values(array_filter($data['failed'], function ($f) use ($since) {
            return $f['at'] > $since;
        }));
        $count = count(array_filter($data['failed'], function ($f) use ($ip) {
            return $f['ip'] === $ip;
        }));
        if ($count >= MAX_FAILED_LOGINS) {
            return 'locked';
        }
        if (!password_verify($password, $data['password'])) {
            $data['failed'][] = ['ip' => $ip, 'at' => time()];
            $data['failed'] = array_slice($data['failed'], -1000);
            return 'wrong';
        }
        return $data;
    });

    if ($result === 'locked') {
        show_login('Too many wrong passwords. Try again in ' . LOCK_MINUTES . ' minutes.', 429);
    } elseif ($result === 'wrong') {
        show_login('Wrong password.', 401);
    } else {
        start_session($result);
    }
}

function start_session(array $data): void
{
    $expires = time() + SESSION_DAYS * 86400;
    set_session($expires . '.' . sign($data, $expires), $expires);
    redirect('./');
}

function set_session(string $value, int $expires): void
{
    setcookie('__Host-session', $value, ['expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
}

function signed_in(array $data): bool
{
    $cookie = $_COOKIE['__Host-session'] ?? '';
    if (!is_string($cookie) || !preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/D', $cookie, $m)) {
        return false;
    }
    return (int) $m[1] > time() && hash_equals(sign($data, (int) $m[1]), $m[2]);
}

function sign(array $data, int $expires): string
{
    return hash_hmac('sha256', 'session:' . $expires, $data['secret']);
}

// Stops other websites from submitting forms to the panel.
function same_origin(): bool
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    return preg_replace('#^https?://#', '', $origin) === $_SERVER['HTTP_HOST'];
}

/* ---------- Pages ---------- */

function show_panel(array $data, array $message = [], int $status = 200): void
{
    $fields = '';
    foreach (GROUPS as $id => $group) {
        $now = $data['codes'][$id] ?? null;
        $value = $message['entered'][$id] ?? $now['code'] ?? '';
        $links = '';
        foreach ($group['sites'] as $site) {
            $links .= '<a href="https://' . esc($site) . '/" target="_blank" rel="noopener">' . esc($site) . '</a> ';
        }
        $fields .= '<section><label for="' . esc($id) . '">' . esc($group['name']) . '</label>'
            . '<input id="' . esc($id) . '" name="' . esc($id) . '" value="' . esc($value) . '" maxlength="40" autocomplete="off" autocapitalize="off" spellcheck="false">'
            . '<p class="note">' . ($now ? 'Live now: <b>' . esc($now['code']) . '</b>, saved ' . show_time($now['at']) : 'No code saved yet. These sites show the code in their own HTML.') . '</p>'
            . '<p class="sites">' . $links . '</p></section>';
    }

    $history = '';
    foreach ($data['history'] as $h) {
        $history .= '<tr><td>' . esc(GROUPS[$h['group']]['name'] ?? $h['group']) . '</td><td><b>' . esc($h['code']) . '</b></td><td>' . show_time($h['at']) . '</td></tr>';
    }

    page('Promo codes', '<header><h1>Promo codes</h1><form method="post" action="./"><button class="plain" name="action" value="logout">Sign out</button></form></header>'
        . (isset($message['ok']) ? '<p class="ok" role="status">' . esc($message['ok']) . '</p>' : '')
        . (isset($message['error']) ? '<p class="error" role="alert">' . esc($message['error']) . '</p>' : '')
        . '<form method="post" action="./"><input type="hidden" name="action" value="save">' . $fields . '<button>Save</button></form>'
        . ($history !== '' ? '<h2>Recent changes</h2><table>' . $history . '</table>' : ''), $status);
}

function show_login(string $error = '', int $status = 200): void
{
    page('Sign in', '<h1>Promo codes</h1>' . ($error !== '' ? '<p class="error" role="alert">' . esc($error) . '</p>' : '')
        . '<form method="post" action="./"><input type="hidden" name="action" value="login"><section><label for="password">Password</label>'
        . '<input id="password" name="password" type="password" autocomplete="current-password" required autofocus></section><button>Sign in</button></form>', $status);
}

function show_setup(string $error = '', int $status = 200): void
{
    page('Choose a password', '<h1>Choose the panel password</h1>' . ($error !== '' ? '<p class="error" role="alert">' . esc($error) . '</p>' : '')
        . '<form method="post" action="./"><input type="hidden" name="action" value="setup"><section>'
        . '<label for="password">Password (at least ' . MIN_PASSWORD . ' characters)</label><input id="password" name="password" type="password" minlength="' . MIN_PASSWORD . '" maxlength="72" autocomplete="new-password" required autofocus></section>'
        . '<section><label for="repeat">Repeat the password</label><input id="repeat" name="repeat" type="password" maxlength="72" autocomplete="new-password" required></section>'
        . '<button>Set password</button></form>', $status);
}

function page(string $title, string $body, int $status = 200): void
{
    $nonce = bin2hex(random_bytes(16));
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'none'; style-src 'nonce-$nonce'; script-src 'nonce-$nonce'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    ?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title><?= esc($title) ?></title>
<style nonce="<?= $nonce ?>">
:root{color-scheme:light dark;--bg:light-dark(#f4f5f7,#14161a);--card:light-dark(#fff,#1e2127);--line:light-dark(#d5d9e0,#3a3f49);--muted:light-dark(#5b6270,#a3aab8);--accent:light-dark(#1957c2,#8db4ff);--on:light-dark(#fff,#0d1b33)}
*{box-sizing:border-box}
body{margin:0 auto;max-width:640px;padding:24px 16px;background:var(--bg);font:16px/1.5 system-ui,sans-serif}
header{display:flex;justify-content:space-between;align-items:center}
h1{font-size:1.5rem;margin:0 0 16px}header h1{margin:0}header{margin-bottom:16px}h2{font-size:1.1rem;margin:32px 0 8px}
section{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:16px;margin-bottom:16px}
label{font-weight:600;display:block;margin-bottom:6px}
input{width:100%;padding:12px;font:600 1.1rem ui-monospace,Consolas,monospace;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:inherit}
button{width:100%;padding:13px;font:600 1rem system-ui,sans-serif;border:0;border-radius:8px;background:var(--accent);color:var(--on);cursor:pointer}
button.plain{width:auto;padding:6px 10px;background:none;color:var(--accent)}
input:focus-visible,button:focus-visible,a:focus-visible{outline:3px solid var(--accent);outline-offset:2px}
a{color:var(--accent)}.note{margin:8px 0;font-size:.9rem;overflow-wrap:anywhere}.sites{margin:0;font-size:.85rem;display:flex;flex-wrap:wrap;gap:4px 12px}
.ok,.error{padding:12px 14px;border-radius:8px;margin:0 0 16px}
.ok{background:light-dark(#dff5e5,#173a22)}.error{background:light-dark(#fde4e1,#4a1d19)}
table{width:100%;border-collapse:collapse;font-size:.9rem}td{padding:8px 8px 8px 0;border-top:1px solid var(--line);overflow-wrap:anywhere}time{color:var(--muted)}
</style></head><body><?= $body ?>

<script nonce="<?= $nonce ?>">document.querySelectorAll("time").forEach(function(t){t.textContent=new Date(t.dateTime).toLocaleString([], {dateStyle:"medium",timeStyle:"short"})})</script>
</body></html>
<?php
}

function redirect(string $to): void
{
    header('Cache-Control: no-store');
    header('Location: ' . $to, true, 303);
}

function field(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? $value : '';
}

function esc(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function show_time(int $at): string
{
    return '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', $at) . '">' . gmdate('Y-m-d H:i', $at) . ' UTC</time>';
}
