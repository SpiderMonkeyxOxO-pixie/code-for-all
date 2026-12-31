<?php
// Promo code panel. See common.php for the list of sites.
require __DIR__ . '/common.php';
require __DIR__ . '/views.php';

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
        if (isset($_GET['status'])) {
            send_json(['error' => 'signed out'], 401);
            return;
        }
        $post ? show_login('You were signed out. Sign in and save again.', 401) : show_login();
        return;
    }
    if ($action === 'save') {
        save();
    } elseif ($action === 'logout') {
        set_session('', 1);
        redirect('./');
    } elseif ($action === 'password') {
        change_password();
    } elseif (isset($_GET['status'])) {
        send_json(check_sites());
    } elseif (query('page') === 'history') {
        show_history($data, query('brand'), trim(query('q')), (int) query('show'));
    } elseif (query('page') === 'settings') {
        show_settings(isset($_GET['changed']) ? ['ok' => 'Password changed. Other devices were signed out.'] : []);
    } else {
        show_panel($data, isset($_GET['saved'])
            ? ['ok' => 'Saved. Visitors see the new code the next time they load a connected site.']
            : ['entered' => reused_code()]);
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
        $data['history'] = array_slice($data['history'], 0, HISTORY_LIMIT);
        return $changes ? ['saved' => true] : ['ok' => 'No changes to save.'];
    });

    if (isset($result['saved'])) {
        redirect('./?saved');
        return;
    }
    show_panel(read_data(), $result, isset($result['error']) ? 400 : 200);
}

// "Use again" on the history page fills in the old code. Nothing changes until Save.
function reused_code(): array
{
    $group = query('use');
    return isset(GROUPS[$group]) && query('code') !== '' ? [$group => query('code')] : [];
}

/* ---------- Site status ---------- */

// Opens every site and looks for the line that loads promo.php.
function check_sites(): array
{
    $line = $_SERVER['HTTP_HOST'] . '/promo.php';
    $result = [];
    $requests = [];
    $multi = function_exists('curl_multi_init') ? curl_multi_init() : null;

    foreach (GROUPS as $group) {
        foreach ($group['sites'] as $site) {
            $result[$site] = 'unknown';
            if ($multi) {
                $curl = curl_init('https://' . $site . '/');
                curl_setopt_array($curl, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                    CURLOPT_TIMEOUT => 10,
                    CURLOPT_ENCODING => '',
                    CURLOPT_USERAGENT => 'Mozilla/5.0 (promo panel check)',
                ]);
                curl_multi_add_handle($multi, $curl);
                $requests[$site] = $curl;
            }
        }
    }

    if ($multi) {
        do {
            $state = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1);
            }
        } while ($running && $state === CURLM_OK);

        foreach ($requests as $site => $curl) {
            if (curl_getinfo($curl, CURLINFO_HTTP_CODE) === 200) {
                $result[$site] = strpos((string) curl_multi_getcontent($curl), $line) !== false ? 'connected' : 'missing';
            }
            curl_multi_remove_handle($multi, $curl);
        }
    }
    return ['sites' => $result];
}

/* ---------- Sign-in ---------- */

function setup(): void
{
    $password = field('password');
    $problem = password_problem($password, field('repeat'));
    if ($problem !== '') {
        show_setup($problem, 400);
        return;
    }
    $data = update_data(function (array &$data) use ($password) {
        if ($data['password'] !== null) {
            return null; // Someone else finished the setup first.
        }
        set_password($data, $password);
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
    $result = check_password(field('password'));
    if (is_string($result)) {
        show_login($result, 401);
    } else {
        start_session($result);
    }
}

function change_password(): void
{
    $password = field('new');
    $problem = password_problem($password, field('repeat'));
    $result = $problem !== '' ? $problem : check_password(field('password'), $password);
    if (is_string($result)) {
        show_settings(['error' => 'The password was not changed. ' . $result], 400);
    } else {
        start_session($result, './?page=settings&changed');
    }
}

function password_problem(string $password, string $repeat): string
{
    if (strlen($password) < MIN_PASSWORD) {
        return 'Use at least ' . MIN_PASSWORD . ' characters.';
    }
    if (strlen($password) > 72) {
        return 'Use at most 72 characters.';
    }
    return $password === $repeat ? '' : "The two new passwords don't match.";
}

// A new secret makes every existing sign-in invalid.
function set_password(array &$data, string $password): void
{
    $data['password'] = password_hash($password, PASSWORD_BCRYPT);
    $data['secret'] = bin2hex(random_bytes(32));
}

// Returns the data when the password is right, or a message when it isn't.
// With $new, the password is changed in the same step.
function check_password(string $password, ?string $new = null)
{
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'];

    return update_data(function (array &$data) use ($ip, $password, $new) {
        $since = time() - LOCK_MINUTES * 60;
        $data['failed'] = array_values(array_filter($data['failed'], function ($f) use ($since) {
            return $f['at'] > $since;
        }));
        $count = count(array_filter($data['failed'], function ($f) use ($ip) {
            return $f['ip'] === $ip;
        }));
        if ($count >= MAX_FAILED_LOGINS) {
            return 'Too many wrong passwords. Try again in ' . LOCK_MINUTES . ' minutes.';
        }
        if (!password_verify($password, $data['password'])) {
            $data['failed'][] = ['ip' => $ip, 'at' => time()];
            $data['failed'] = array_slice($data['failed'], -1000);
            return 'Wrong password.';
        }
        if ($new !== null) {
            set_password($data, $new);
        }
        return $data;
    });
}

function start_session(array $data, string $to = './'): void
{
    $expires = time() + SESSION_DAYS * 86400;
    set_session($expires . '.' . sign($data, $expires), $expires);
    redirect($to);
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

/* ---------- Requests and responses ---------- */

function field(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? $value : '';
}

function query(string $name): string
{
    $value = $_GET[$name] ?? '';
    return is_string($value) ? $value : '';
}

function redirect(string $to): void
{
    header('Cache-Control: no-store');
    header('Location: ' . $to, true, 303);
}

function send_json(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data);
}
