<?php
// LMC Advent of AI – komplettes Backend. Benötigt PHP 8.0+ mit pdo_sqlite und mbstring.
declare(strict_types=1);

// private/ liegt neben dem Web-Verzeichnis und ist damit von außen nicht abrufbar.
define('PRIV', dirname(__DIR__) . '/private');
const MIME = [
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'txt' => 'text/plain; charset=utf-8', 'csv' => 'text/csv; charset=utf-8', 'json' => 'application/json', 'pdf' => 'application/pdf',
];
const SESSION_DAYS = 40;
// Englische Fassung der Meldungen; der deutsche Text ist der Schlüssel.
const EN = [
    'Serverfehler. Bitte versuche es später noch einmal.' => 'Server error. Please try again later.',
    'Der Adventskalender ist beendet. Alle Konten und Spielstände wurden gelöscht.' => 'The Advent calendar has ended. All accounts and scores have been deleted.',
    'Zu viele Versuche. Bitte warte ein paar Minuten.' => 'Too many attempts. Please wait a few minutes.',
    'Mitspielen geht nur mit einer @%s-Adresse.' => 'You need an @%s address to play.',
    'Die Mail konnte nicht verschickt werden. Bitte versuche es später noch einmal.' => 'The email could not be sent. Please try again later.',
    'Bitte melde dich zuerst an.' => 'Please sign in first.',
    'Dieses Türchen ist nicht in Arbeit.' => 'This door is not in progress.',
    'Ungültige Anfrage.' => 'Invalid request.',
    'Nicht gefunden.' => 'Not found.',
    'Unbekannte Aktion.' => 'Unknown action.',
    'Das Passwort braucht mindestens 8 Zeichen.' => 'The password needs at least 8 characters.',
    'Nickname: 2–24 Zeichen aus Buchstaben, Ziffern, Leerzeichen, Punkt, Binde- und Unterstrich.' => 'Nickname: 2–24 characters – letters, digits, spaces, dots, hyphens and underscores.',
    'Dieser Nickname ist schon vergeben.' => 'This nickname is already taken.',
    'Der Code ist abgelaufen. Bitte fordere einen neuen an.' => 'The code has expired. Please request a new one.',
    'Der Code stimmt nicht.' => 'The code is incorrect.',
    'Der Nickname wurde inzwischen vergeben. Bitte lege das Konto mit einem anderen an.' => 'That nickname has just been taken. Please create the account with a different one.',
    'E-Mail oder Passwort stimmt nicht.' => 'Email or password is incorrect.',
    'Dieses Türchen ist noch nicht offen.' => 'This door is not open yet.',
    'Löse zuerst das vorherige Türchen – oder gib es auf.' => 'Solve the previous door first – or give it up.',
    'Bitte gib eine Lösung ein.' => 'Please enter an answer.',
];

$cfg = require PRIV . '/config.php';
// Nur der lokale Testserver (php -S) gilt als Testmodus – auf dem Hosting ist er nie aktiv.
$DEV = PHP_SAPI === 'cli-server';
$PREVIEW = $DEV && getenv('AOAI_PREVIEW') === '1';
// Sprache der Rätsel und Meldungen: Deutsch, auf Wunsch Englisch.
$LANG = ($_GET['lang'] ?? '') === 'en' ? 'en' : 'de';
// Anmeldung über Azure (Entra ID) statt über einen Code per Mail – siehe private/config.php.
$ENTRA = $cfg['login'] === 'entra';

date_default_timezone_set($cfg['timeZone']);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
set_exception_handler(function (Throwable $e): void {
    error_log('aoai: ' . $e);
    fail(500, 'Serverfehler. Bitte versuche es später noch einmal.');
});

// Ab dem Stichtag ist Schluss: Die Datenbank wird beim ersten Aufruf gelöscht und nicht wieder angelegt.
if (date('Y-m-d') >= $cfg['purgeDate']) {
    foreach (glob(dataDir() . '/aoai.sqlite*') ?: [] as $f) unlink($f);
    fail(410, 'Der Adventskalender ist beendet. Alle Konten und Spielstände wurden gelöscht.');
}

// ---------- Grundlagen ----------
function out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// $msg ist der deutsche Text (mit %s-Platzhaltern); auf Englisch kommt die Fassung aus EN.
function fail(int $code, string $msg, string ...$args): void
{
    global $LANG;
    out(['error' => vsprintf($LANG === 'en' ? EN[$msg] ?? $msg : $msg, $args)], $code);
}

// Ordner der Datenbank. Auf Azure per App-Einstellung AOAI_DATA_DIR außerhalb des Deployments legen.
function dataDir(): string
{
    return getenv('AOAI_DATA_DIR') ?: PRIV . '/data';
}

function db(): PDO
{
    static $pdo;
    if ($pdo) return $pdo;
    $dir = dataDir();
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $pdo = new PDO('sqlite:' . $dir . '/aoai.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_TIMEOUT, 5);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('
        CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY, v TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY, email_hash TEXT NOT NULL UNIQUE, nick TEXT NOT NULL,
            nick_key TEXT NOT NULL UNIQUE, pass TEXT NOT NULL, game_best INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS pending(email_hash TEXT PRIMARY KEY, nick TEXT NOT NULL, pass TEXT NOT NULL,
            code TEXT NOT NULL, expires INTEGER NOT NULL, tries INTEGER NOT NULL DEFAULT 0);
        CREATE TABLE IF NOT EXISTS sessions(token TEXT PRIMARY KEY, user_id INTEGER NOT NULL, expires INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS progress(user_id INTEGER NOT NULL, door INTEGER NOT NULL, opened INTEGER NOT NULL,
            solved INTEGER, gaveup INTEGER, wrong INTEGER NOT NULL DEFAULT 0, hints INTEGER NOT NULL DEFAULT 0,
            PRIMARY KEY(user_id, door));
        CREATE TABLE IF NOT EXISTS hits(k TEXT NOT NULL, t INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS hits_k ON hits(k, t);
    ');
    return $pdo;
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}

function secret(): string
{
    static $s;
    if (!$s) {
        q("INSERT OR IGNORE INTO meta(k, v) VALUES('secret', ?)", [bin2hex(random_bytes(32))]);
        $s = (string)q("SELECT v FROM meta WHERE k = 'secret'")->fetchColumn();
    }
    return $s;
}

// Höchstens $max Aufrufe pro $window Sekunden je Schlüssel.
function throttle(string $key, int $max, int $window): void
{
    $now = time();
    q('DELETE FROM hits WHERE t < ?', [$now - 86400]);
    if (q('SELECT COUNT(*) FROM hits WHERE k = ? AND t > ?', [$key, $now - $window])->fetchColumn() >= $max) {
        fail(429, 'Zu viele Versuche. Bitte warte ein paar Minuten.');
    }
    q('INSERT INTO hits(k, t) VALUES(?, ?)', [$key, $now]);
}

// ---------- Konten ----------
// Liefert [Adresse, Fingerabdruck]. Gespeichert wird nur der Fingerabdruck, nie die Adresse selbst.
function email(string $raw): array
{
    global $cfg;
    $email = strtolower(trim($raw));
    $domains = implode('|', array_map(fn($d) => preg_quote($d, '/'), $cfg['emailDomains']));
    if (strlen($email) > 120 || !preg_match('/^[a-z0-9][a-z0-9._-]*@(' . $domains . ')$/', $email)) {
        fail(400, 'Mitspielen geht nur mit einer @%s-Adresse.', $cfg['emailDomains'][0]);
    }
    return [$email, hash_hmac('sha256', $email, secret())];
}

function sendCode(string $email, string $code): void
{
    global $cfg, $DEV, $LANG;
    if ($DEV) return;
    $en = $LANG === 'en';
    $subject = '=?UTF-8?B?' . base64_encode($cfg['title'] . ($en ? ': your sign-in code' : ': dein Anmeldecode')) . '?=';
    $body = $en
        ? "Hello!\n\nYour code for {$cfg['title']} is: $code\n\n"
            . "It is valid for 15 minutes. If you did not request it, just ignore this email.\n"
        : "Hallo!\n\nDein Code für {$cfg['title']} lautet: $code\n\n"
            . "Er ist 15 Minuten gültig. Falls du ihn nicht angefordert hast, ignoriere diese Mail einfach.\n";
    $headers = "From: {$cfg['mailFrom']}\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    if (!mail($email, $subject, $body, $headers, '-f' . $cfg['mailFrom'])) {
        fail(500, 'Die Mail konnte nicht verschickt werden. Bitte versuche es später noch einmal.');
    }
}

function startSession(int $uid): void
{
    global $DEV;
    $token = bin2hex(random_bytes(32));
    $expires = time() + SESSION_DAYS * 86400;
    q('DELETE FROM sessions WHERE expires < ?', [time()]);
    q('INSERT INTO sessions(token, user_id, expires) VALUES(?, ?, ?)', [hash('sha256', $token), $uid, $expires]);
    setcookie('aoai', $token, ['expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => !$DEV]);
    $_COOKIE['aoai'] = $token;
}

// Entra-Modus: Azure setzt diese Kopfzeile nach der Anmeldung selbst (Angaben des Browsers verwirft es).
// Gespeichert wird davon nur der Fingerabdruck.
function principal(): ?string
{
    $id = $_SERVER['HTTP_X_MS_CLIENT_PRINCIPAL_ID'] ?? $_SERVER['HTTP_X_MS_CLIENT_PRINCIPAL_NAME'] ?? '';
    return $id === '' ? null : hash_hmac('sha256', strtolower($id), secret());
}

function user(): ?array
{
    global $ENTRA;
    if ($ENTRA) {
        $hash = principal();
        return $hash ? (q('SELECT id, nick FROM users WHERE email_hash = ?', [$hash])->fetch() ?: null) : null;
    }
    $token = $_COOKIE['aoai'] ?? '';
    if (!is_string($token) || $token === '') return null;
    return q('SELECT u.id, u.nick FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.token = ? AND s.expires > ?',
        [hash('sha256', $token), time()])->fetch() ?: null;
}

function need(): array
{
    $u = user();
    if (!$u) fail(401, 'Bitte melde dich zuerst an.');
    return $u;
}

// Prüft einen neuen Nickname und liefert ihn bereinigt zurück.
function newNick(string $raw): string
{
    $nick = trim((string)preg_replace('/\s+/u', ' ', $raw));
    if (mb_strlen($nick) < 2 || mb_strlen($nick) > 24 || !preg_match('/^[\p{L}\p{N} ._-]+$/u', $nick)) {
        fail(400, 'Nickname: 2–24 Zeichen aus Buchstaben, Ziffern, Leerzeichen, Punkt, Binde- und Unterstrich.');
    }
    if (q('SELECT 1 FROM users WHERE nick_key = ?', [mb_strtolower($nick)])->fetchColumn()) {
        fail(409, 'Dieser Nickname ist schon vergeben.');
    }
    return $nick;
}

// ---------- Rätsel ----------
function puzzle(int $day): ?array
{
    static $cache = [];
    if (!array_key_exists($day, $cache)) {
        $dir = PRIV . sprintf('/puzzles/%02d', $day);
        $p = is_file("$dir/puzzle.json") ? json_decode((string)file_get_contents("$dir/puzzle.json"), true) : null;
        $cache[$day] = is_array($p) ? $p + ['dir' => $dir] : null;
    }
    return $cache[$day];
}

// Angabe aus puzzle.json in der gewählten Sprache. Englisches steht dort unter "en"; fehlt es, gilt das Deutsche.
function loc(array $p, string $key, $default = '')
{
    global $LANG;
    return $p[$LANG][$key] ?? $p[$key] ?? $default;
}

// task.md bzw. solution.md; die englische Fassung heißt task.en.md bzw. solution.en.md.
function text(array $p, string $name): string
{
    global $LANG;
    foreach (["$name.$LANG.md", "$name.md"] as $file) {
        if (is_file("{$p['dir']}/$file")) return (string)file_get_contents("{$p['dir']}/$file");
    }
    return '';
}

function rewardFile(array $p): ?string
{
    foreach (['png', 'jpg', 'jpeg', 'gif', 'webp'] as $ext) {
        if (is_file("{$p['dir']}/reward.$ext")) return "{$p['dir']}/reward.$ext";
    }
    return null;
}

// Bei der Eingabe zählen nur Buchstaben und Ziffern, Groß-/Kleinschreibung ist egal.
function norm(string $s): string
{
    return (string)preg_replace('/[^A-Z0-9]/', '', strtoupper($s));
}

function released(int $day): bool
{
    global $cfg, $PREVIEW;
    return $PREVIEW || date('Y-m-d\TH') >= sprintf('%04d-%02d-%02dT%02d', $cfg['year'], $cfg['month'], $day, $cfg['releaseHour']);
}

// 100 Punkte + bis zu 100 Tempo-Bonus (fällt in 10 Minuten auf 0), −10 je Fehlversuch, −15 je Hinweis, mindestens 20.
function points(array $r): int
{
    if (!$r['solved']) return 0;
    $bonus = (int)round(100 * max(0, 1 - ($r['solved'] - $r['opened']) / 600));
    return max(20, 100 + $bonus - 10 * $r['wrong'] - 15 * $r['hints']);
}

function row(array $u, int $day): ?array
{
    return q('SELECT * FROM progress WHERE user_id = ? AND door = ?', [$u['id'], $day])->fetch() ?: null;
}

// Status je Türchen. Ein Türchen ist erst "open", wenn alle früheren gelöst oder aufgegeben sind
// (im Testmodus mit AOAI_PREVIEW=1 sind alle frei wählbar).
function doors(?array $u): array
{
    global $cfg, $PREVIEW;
    $rows = [];
    if ($u) foreach (q('SELECT * FROM progress WHERE user_id = ?', [$u['id']]) as $r) $rows[(int)$r['door']] = $r;
    $list = [];
    $free = true;
    foreach ($cfg['days'] as $day) {
        $r = $rows[$day] ?? null;
        if (!released($day)) $status = 'locked';
        elseif (!puzzle($day)) $status = 'empty';
        elseif ($r && $r['solved']) $status = 'solved';
        elseif ($r && $r['gaveup']) $status = 'gaveup';
        elseif ($r) $status = 'started';
        else $status = $free || $PREVIEW ? 'open' : 'waiting';
        if (in_array($status, ['open', 'started', 'waiting'], true)) $free = false;
        $list[$day] = ['status' => $status, 'row' => $r];
    }
    return $list;
}

function state(): array
{
    global $cfg, $ENTRA;
    $u = user();
    $doors = [];
    foreach (doors($u) as $day => $d) {
        $e = ['day' => $day, 'status' => $d['status'], 'today' => date('Y-n-j') === "{$cfg['year']}-{$cfg['month']}-$day"];
        if ($d['status'] === 'solved') {
            $p = puzzle($day);
            $e += ['points' => points($d['row']), 'emoji' => $p['emoji'] ?? '🎁', 'image' => rewardFile($p) !== null];
        }
        $doors[] = $e;
    }
    // Die Rangliste sehen nur angemeldete Mitspielende.
    $players = [];
    if ($u) {
        $sql = 'SELECT u.nick, p.opened, p.solved, p.wrong, p.hints FROM progress p JOIN users u ON u.id = p.user_id WHERE p.solved IS NOT NULL';
        foreach (q($sql) as $r) {
            $pl = &$players[$r['nick']];
            $pl ??= ['nick' => $r['nick'], 'doors' => 0, 'points' => 0, 'seconds' => 0];
            $pl['doors']++;
            $pl['points'] += points($r);
            $pl['seconds'] += $r['solved'] - $r['opened'];
            unset($pl);
        }
    }
    $board = array_values($players);
    usort($board, fn($a, $b) => [$b['points'], $a['seconds']] <=> [$a['points'], $b['seconds']]);
    return [
        'title' => $cfg['title'], 'month' => $cfg['month'], 'releaseHour' => $cfg['releaseHour'], 'bigDay' => $cfg['bigDay'],
        'domain' => $cfg['emailDomains'][0], 'user' => $u ? ['nick' => $u['nick']] : null, 'doors' => $doors, 'board' => $board,
        'purgeDate' => $cfg['purgeDate'], 'login' => $cfg['login'], 'needNick' => $ENTRA && !$u && principal() !== null,
    ];
}

// Inhalt eines geöffneten Türchens. Die Auflösung gibt es erst nach Lösen oder Aufgeben.
function doorView(array $u, int $day): array
{
    $p = puzzle($day);
    $r = row($u, $day);
    $hints = loc($p, 'hints', []);
    $status = $r['solved'] ? 'solved' : ($r['gaveup'] ? 'gaveup' : 'started');
    $v = [
        'day' => $day, 'status' => $status, 'title' => loc($p, 'title'), 'topic' => loc($p, 'topic'), 'tools' => loc($p, 'tools'),
        'task' => text($p, 'task'), 'attachments' => loc($p, 'attachments', []),
        'hints' => array_slice($hints, 0, (int)$r['hints']), 'hintsTotal' => count($hints),
        'wrong' => (int)$r['wrong'], 'elapsed' => time() - $r['opened'],
    ];
    if ($status !== 'started') {
        $v += [
            'solution' => text($p, 'solution'), 'emoji' => $p['emoji'] ?? '🎁',
            'image' => $status === 'solved' && rewardFile($p) !== null,
            'points' => points($r), 'seconds' => ($r['solved'] ?: $r['gaveup']) - $r['opened'],
        ];
    }
    return $v;
}

// Zeile eines Türchens, das gerade in Arbeit ist.
function started(array $u, int $day): array
{
    $r = row($u, $day);
    if (!$r || $r['solved'] || $r['gaveup'] || !puzzle($day)) fail(409, 'Dieses Türchen ist nicht in Arbeit.');
    return $r;
}

function sendFile(string $path, bool $download): void
{
    $type = MIME[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($path));
    if ($download || !str_starts_with($type, 'image/')) {
        header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    }
    readfile($path);
    exit;
}

function gameTop(): array
{
    return q('SELECT nick, game_best AS score FROM users WHERE game_best > 0 ORDER BY game_best DESC, id LIMIT 10')->fetchAll();
}

// ---------- Anfragen ----------
$action = $_GET['a'] ?? '';
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$in = [];
if ($post) {
    // JSON-Pflicht: Eine fremde Seite kann so keine Aktion auslösen (zusätzlich zum SameSite-Cookie).
    if (!str_starts_with(strtolower(ltrim($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) fail(415, 'Ungültige Anfrage.');
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) fail(400, 'Ungültige Anfrage.');
}
$str = fn(string $k): string => is_string($in[$k] ?? null) ? $in[$k] : '';
$day = $post ? $in['door'] ?? 0 : $_GET['door'] ?? 0;
$day = is_numeric($day) ? (int)$day : 0;

if (!$post) {
    switch ($action) {
        case 'state':
            out(['state' => state()]);
        case 'game':
            out(['top' => gameTop()]);
        case 'file':
        case 'reward':
            $u = need();
            $r = row($u, $day);
            $p = $r ? puzzle($day) : null;
            if (!$p) fail(404, 'Nicht gefunden.');
            if ($action === 'file') {
                // Nur Dateien, die in puzzle.json als Anhang stehen (deutsch oder englisch).
                $name = $_GET['name'] ?? '';
                $allowed = array_merge($p['attachments'] ?? [], $p['en']['attachments'] ?? []);
                if (!is_string($name) || !in_array($name, $allowed, true)) fail(404, 'Nicht gefunden.');
                sendFile("{$p['dir']}/$name", isset($_GET['dl']));
            }
            $file = rewardFile($p);
            if (!$r['solved'] || !$file) fail(404, 'Nicht gefunden.');
            sendFile($file, false);
    }
    fail(404, 'Unbekannte Aktion.');
}

// Im Entra-Modus gibt es keine eigenen Konten mit Passwort.
if ($ENTRA && in_array($action, ['register', 'verify', 'login', 'logout'], true)) fail(404, 'Unbekannte Aktion.');

switch ($action) {
    // Entra-Modus: Azure hat schon angemeldet, beim ersten Besuch fehlt nur noch der Nickname.
    case 'nick':
        $hash = $ENTRA ? principal() : null;
        if (!$hash) fail(401, 'Bitte melde dich zuerst an.');
        if (!user()) {
            $nick = newNick($str('nick'));
            try {
                q('INSERT INTO users(email_hash, nick, nick_key, pass, created) VALUES(?, ?, ?, ?, ?)',
                    [$hash, $nick, mb_strtolower($nick), '', time()]);
            } catch (PDOException $e) {
                fail(409, 'Dieser Nickname ist schon vergeben.');
            }
        }
        out(['state' => state()]);

    // Neues Konto – oder neues Passwort, falls es zu der Adresse schon ein Konto gibt.
    case 'register':
        [$email, $hash] = email($str('email'));
        $pass = $str('password');
        if (strlen($pass) < 8 || strlen($pass) > 200) fail(400, 'Das Passwort braucht mindestens 8 Zeichen.');
        $existing = q('SELECT nick FROM users WHERE email_hash = ?', [$hash])->fetchColumn();
        $nick = $existing !== false ? $existing : newNick($str('nick'));
        throttle("mail:$hash", 3, 900);
        // Großzügig, weil viele Mitspielende über dieselbe Firmen-IP kommen.
        throttle('mailip:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 300, 3600);
        $code = sprintf('%06d', random_int(0, 999999));
        q('INSERT OR REPLACE INTO pending(email_hash, nick, pass, code, expires, tries) VALUES(?, ?, ?, ?, ?, 0)',
            [$hash, $nick, password_hash($pass, PASSWORD_DEFAULT), hash_hmac('sha256', $code, secret()), time() + 900]);
        sendCode($email, $code);
        out(['ok' => true] + ($DEV ? ['devCode' => $code] : []));

    case 'verify':
        [, $hash] = email($str('email'));
        throttle("verify:$hash", 10, 900);
        $p = q('SELECT * FROM pending WHERE email_hash = ?', [$hash])->fetch();
        if (!$p || $p['expires'] < time() || $p['tries'] >= 5) fail(400, 'Der Code ist abgelaufen. Bitte fordere einen neuen an.');
        if (!hash_equals($p['code'], hash_hmac('sha256', trim($str('code')), secret()))) {
            q('UPDATE pending SET tries = tries + 1 WHERE email_hash = ?', [$hash]);
            fail(400, 'Der Code stimmt nicht.');
        }
        $uid = q('SELECT id FROM users WHERE email_hash = ?', [$hash])->fetchColumn();
        if ($uid !== false) {
            q('UPDATE users SET pass = ? WHERE id = ?', [$p['pass'], $uid]);
            q('DELETE FROM sessions WHERE user_id = ?', [$uid]);
        } else {
            try {
                q('INSERT INTO users(email_hash, nick, nick_key, pass, created) VALUES(?, ?, ?, ?, ?)',
                    [$hash, $p['nick'], mb_strtolower($p['nick']), $p['pass'], time()]);
            } catch (PDOException $e) {
                fail(409, 'Der Nickname wurde inzwischen vergeben. Bitte lege das Konto mit einem anderen an.');
            }
            $uid = db()->lastInsertId();
        }
        q('DELETE FROM pending WHERE email_hash = ?', [$hash]);
        startSession((int)$uid);
        out(['state' => state()]);

    case 'login':
        [, $hash] = email($str('email'));
        throttle("login:$hash", 10, 900);
        $u = q('SELECT id, pass FROM users WHERE email_hash = ?', [$hash])->fetch();
        if (!$u || !password_verify($str('password'), $u['pass'])) fail(401, 'E-Mail oder Passwort stimmt nicht.');
        startSession((int)$u['id']);
        out(['state' => state()]);

    case 'logout':
        if (is_string($_COOKIE['aoai'] ?? null)) q('DELETE FROM sessions WHERE token = ?', [hash('sha256', $_COOKIE['aoai'])]);
        setcookie('aoai', '', ['expires' => 1, 'path' => '/']);
        unset($_COOKIE['aoai']);
        out(['state' => state()]);

    // Öffnet ein Türchen (die Zeit läuft ab dem ersten Öffnen) oder zeigt ein schon geöffnetes.
    case 'open':
        $u = need();
        $status = doors($u)[$day]['status'] ?? 'locked';
        if ($status === 'locked' || $status === 'empty') fail(404, 'Dieses Türchen ist noch nicht offen.');
        if ($status === 'waiting') fail(409, 'Löse zuerst das vorherige Türchen – oder gib es auf.');
        q('INSERT OR IGNORE INTO progress(user_id, door, opened) VALUES(?, ?, ?)', [$u['id'], $day, time()]);
        out(['door' => doorView($u, $day), 'state' => state()]);

    case 'hint':
        $u = need();
        $r = started($u, $day);
        if ($r['hints'] < count(puzzle($day)['hints'] ?? [])) {
            q('UPDATE progress SET hints = hints + 1 WHERE user_id = ? AND door = ?', [$u['id'], $day]);
        }
        out(['door' => doorView($u, $day)]);

    case 'answer':
        $u = need();
        started($u, $day);
        $given = norm($str('answer'));
        if ($given === '') fail(400, 'Bitte gib eine Lösung ein.');
        throttle("answer:{$u['id']}", 30, 300);
        $correct = in_array($given, array_map('norm', puzzle($day)['answers']), true);
        if ($correct) q('UPDATE progress SET solved = ? WHERE user_id = ? AND door = ?', [time(), $u['id'], $day]);
        else q('UPDATE progress SET wrong = wrong + 1 WHERE user_id = ? AND door = ?', [$u['id'], $day]);
        out(['correct' => $correct, 'door' => doorView($u, $day), 'state' => state()]);

    case 'giveup':
        $u = need();
        started($u, $day);
        q('UPDATE progress SET gaveup = ? WHERE user_id = ? AND door = ?', [time(), $u['id'], $day]);
        out(['door' => doorView($u, $day), 'state' => state()]);

    // Highscore des versteckten Lok-Spiels (zählt nicht für die Rangliste).
    case 'game':
        $u = need();
        $score = max(0, min(5000, is_numeric($in['score'] ?? null) ? (int)$in['score'] : 0));
        q('UPDATE users SET game_best = MAX(game_best, CAST(? AS INTEGER)) WHERE id = ?', [$score, $u['id']]);
        out(['top' => gameTop()]);
}
fail(404, 'Unbekannte Aktion.');
