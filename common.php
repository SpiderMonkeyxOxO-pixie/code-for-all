<?php
// Shared by index.php (the panel) and promo.php (the script the sites load).

// To add a site, add its domain (without www) to a group.
const GROUPS = [
    'rejekihub' => [
        'name' => 'Rejekihub',
        'sites' => ['rejekihubofficialsite.com', 'rejekihubofficial.com', 'rejekihubsite.com'],
    ],
    'yono777' => [
        'name' => 'Yono 777',
        'sites' => [
            'yono-777.vip',
            'newuonogamevip.com',
            'newuonogameplay.com',
            'yono-777e.com',
            'yono-777c.com',
            'yono-777b.com',
        ],
    ],
];

// Codes, history and the password hash. Created by the panel.
// The first line makes the file show nothing if someone opens it in a browser.
const DATA_FILE = __DIR__ . '/data.php';
const DATA_GUARD = "<?php http_response_code(404); exit; ?>\n";

// How many past codes to keep.
const HISTORY_LIMIT = 500;

function read_data(): array
{
    $empty = ['password' => null, 'secret' => null, 'codes' => [], 'history' => [], 'failed' => []];
    clearstatcache();
    if (!file_exists(DATA_FILE)) {
        return $empty;
    }
    $raw = file_get_contents(DATA_FILE);
    $data = $raw === false ? null : json_decode(substr($raw, strlen(DATA_GUARD)), true);
    if (!is_array($data)) {
        // Never treat a damaged file as "no password set yet".
        throw new RuntimeException('data.php cannot be read');
    }
    return $data + $empty;
}

// Runs $change on the data while holding a lock, then saves it in one step.
function update_data(callable $change)
{
    $lock = fopen(__DIR__ . '/lock.php', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('The folder is not writable');
    }
    try {
        $data = read_data();
        $result = $change($data);
        $temp = __DIR__ . '/data-new.php';
        $text = DATA_GUARD . json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($temp, $text) !== strlen($text) || !rename($temp, DATA_FILE)) {
            throw new RuntimeException('data.php could not be saved');
        }
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
