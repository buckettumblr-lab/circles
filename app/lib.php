<?php
declare(strict_types=1);

// ---------- ค่าตั้งต้น ----------
if (!is_file(__DIR__ . '/config.php')) {
    http_response_code(500);
    exit('ยังไม่มีไฟล์ config.php บนเซิร์ฟเวอร์');
}
$CFG = require __DIR__ . '/config.php';
// เว็บนี้เป็นแบบไหน: 'circles' (หน้าตาขาว ระดับการมองเห็น 3 ขั้น) หรือ 'orbit' (อวกาศมืด 5 ขั้น + Black Hole)
// เปลี่ยนเลขนี้ทุกครั้งที่แก้ CSS/JS เพื่อให้เบราว์เซอร์โหลดไฟล์ใหม่
const ASSET_V = '20';
define('FLAVOR', ($CFG['flavor'] ?? 'circles') === 'orbit' ? 'orbit' : 'circles');
function is_orbit(): bool
{
    return FLAVOR === 'orbit';
}
date_default_timezone_set('Asia/Bangkok');

define('BASE', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/') . '/');

ini_set('session.use_strict_mode', '1');
session_name('circles_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => BASE,
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

// ---------- ฐานข้อมูล ----------
function db(): PDO
{
    static $pdo = null;
    global $CFG;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . ($CFG['db_host'] ?? 'localhost') . ';dbname=' . $CFG['db_name'] . ';charset=utf8mb4',
            $CFG['db_user'],
            $CFG['db_pass'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

// ---------- ตัวช่วยทั่วไป ----------
function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// ---------- ที่อยู่หน้า (URL) ----------
// เปิด rewrite ได้ -> /circles/username, /circles/messages, /circles/post/12
// ยังไม่เปิด -> /circles/?p=profile&u=username (ใช้ได้เสมอ)
function pretty_urls(): bool
{
    return setting('pretty_urls') === '1';
}

const ROUTE_PAGES = [
    'home' => '', 'blackbox' => 'blackbox', 'people' => 'people', 'friends' => 'friends', 'circles' => 'circles', 'notifications' => 'notifications',
    'messages' => 'messages', 'support' => 'support', 'ticket' => 'ticket',
    'edit' => 'settings', 'login' => 'login', 'register' => 'register', 'logout' => 'logout', 'act' => 'act',
    'admin' => 'admin', 'admin_user' => 'admin/user', 'admin_tickets' => 'admin/tickets', 'admin_settings' => 'admin/settings',
];

// ชื่อที่ห้ามใช้เป็นชื่อผู้ใช้ เพราะชนกับหน้าของระบบ
const RESERVED_NAMES = [
    'home', 'blackbox', 'people', 'friends', 'circles', 'notifications', 'messages', 'support', 'ticket', 'settings', 'edit', 'login', 'register',
    'logout', 'act', 'admin', 'post', 'posts', 'profile', 'assets', 'uploads', 'demo', 'google', 'index', 'favicon',
    'manifest', 'api', 'about', 'help', 'search', 'explore', 'root', 'system', 'circle', 'www',
];

function username_ok(string $u): bool
{
    return (bool)preg_match('/^[a-z0-9_]{3,30}$/', $u) && !in_array($u, RESERVED_NAMES, true);
}

function url(string $page, array $params = []): string
{
    if (!pretty_urls()) {
        return BASE . '?' . http_build_query(['p' => $page] + $params);
    }
    if ($page === 'profile') {
        $path = rawurlencode((string)($params['u'] ?? ''));
        unset($params['u']);
    } elseif ($page === 'post') {
        $path = 'post/' . (int)($params['id'] ?? 0);
        unset($params['id']);
    } else {
        $path = ROUTE_PAGES[$page] ?? $page;
    }
    return BASE . $path . ($params ? '?' . http_build_query($params) : '');
}

function profile_url(string $username): string
{
    return url('profile', ['u' => $username]);
}

function post_url(int $id): string
{
    return url('post', ['id' => $id]);
}

// ที่อยู่ย้อนกลับหลังกดปุ่ม ต้องเป็นหน้าในระบบเท่านั้น
function safe_back(string $back, string $fallback): string
{
    if ($back !== '' && str_starts_with($back, BASE) && !str_contains($back, '//') && !preg_match('/[\r\n\\\\]/', $back)) return $back;
    return $fallback;
}

function not_found(string $msg = 'ไม่พบหน้านี้'): never
{
    http_response_code(404);
    page_start($msg);
    echo '<header class="head"><div><h1>' . e($msg) . '</h1></div></header><div class="card"><p class="muted">ลิงก์อาจผิด หรือเนื้อหาถูกลบไปแล้ว</p><a class="btn" href="' . e(url('home')) . '">กลับหน้าแรก</a></div>';
    page_end();
    exit;
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function post(string $key): string
{
    return trim((string)($_POST[$key] ?? ''));
}

function flash(?string $msg = null, string $kind = 'ok'): ?array
{
    if ($msg !== null) {
        $_SESSION['flash'] = [$kind, $msg];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function ago(?string $dt): string
{
    if (!$dt) return '-';
    $t = strtotime($dt);
    $d = time() - $t;
    if ($d < 60) return 'เมื่อกี้';
    if ($d < 3600) return floor($d / 60) . ' นาที';
    if ($d < 86400) return floor($d / 3600) . ' ชม.';
    if ($d < 172800) return 'เมื่อวาน ' . date('H:i', $t);
    return thai_date($dt);
}

function thai_date(?string $dt, bool $time = true): string
{
    if (!$dt) return '-';
    $m = ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];
    $t = strtotime($dt);
    $s = (int)date('j', $t) . ' ' . $m[(int)date('n', $t)] . ' ' . ((int)date('Y', $t) + 543);
    return $time ? $s . ' ' . date('H:i', $t) : $s;
}

function initial(string $name): string
{
    $n = preg_replace('/^(พี่|น้อง|คุณ)/u', '', $name);
    $n = preg_replace('/^[เแโใไ]/u', '', (string)$n);
    return mb_strtoupper(mb_substr($n !== '' ? $n : $name, 0, 1));
}

function avatar(array $u, int $size = 40): string
{
    $s = (int)$size;
    if (!empty($u['avatar_path'])) {
        return '<img class="av" src="' . e(BASE . $u['avatar_path']) . '" width="' . $s . '" height="' . $s . '" alt="">';
    }
    $colors = ['#157F66', '#1E9E80', '#2FB394', '#178A85', '#3A9E8C', '#0F6E5A', '#26A69A', '#1F8A8A'];
    $c = $colors[((int)($u['id'] ?? 0)) % count($colors)];
    return '<span class="av" style="width:' . $s . 'px;height:' . $s . 'px;background:' . $c . ';font-size:' . round($s * 0.42) . 'px" aria-hidden="true">'
        . e(initial((string)($u['display_name'] ?? '?'))) . '</span>';
}

// ---------- ผู้ใช้และสิทธิ์ ----------
function me(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $row = q('SELECT * FROM users WHERE id = ?', [(int)$_SESSION['uid']])->fetch();
            if ($row && $row['status'] === 'active') {
                $u = $row;
            } else {
                unset($_SESSION['uid']);
            }
        }
    }
    return $u;
}

function need_login(): array
{
    $u = me();
    if (!$u) redirect(url('login'));
    return $u;
}

function need_admin(): array
{
    $u = need_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        page_start('ไม่มีสิทธิ์');
        echo '<div class="card"><h1>ไม่มีสิทธิ์เข้าหน้านี้</h1><p>หน้านี้สำหรับผู้ดูแลระบบเท่านั้น</p></div>';
        page_end();
        exit;
    }
    return $u;
}

function csrf(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf() . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('ฟอร์มหมดอายุ กรุณากลับไปหน้าเดิมแล้วลองใหม่');
    }
}

function admin_log(int $adminId, ?int $targetId, string $action, ?string $detail = null): void
{
    q('INSERT INTO admin_logs (admin_id, target_user_id, action, detail) VALUES (?,?,?,?)', [$adminId, $targetId, $action, $detail]);
}

function badges(array $u): array
{
    $b = [
        'messages' => (int)q('SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND read_at IS NULL', [$u['id']])->fetchColumn(),
        'support'  => (int)q('SELECT COUNT(*) FROM tickets WHERE user_id = ? AND user_unread = 1', [$u['id']])->fetchColumn(),
        'admin'    => 0,
        'notifications' => (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$u['id']])->fetchColumn(),
        'friends'  => (int)q("SELECT COUNT(*) FROM friendships WHERE addressee_id = ? AND status = 'pending'", [$u['id']])->fetchColumn(),
    ];
    if ($u['role'] === 'admin') {
        $b['admin'] = (int)q("SELECT COUNT(*) FROM tickets WHERE admin_unread = 1 AND status <> 'closed'")->fetchColumn();
    }
    return $b;
}

// ---------- ค่าตั้งระบบ (ตาราง settings) ----------
function setting(string $key, ?string $default = null): ?string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (q('SELECT k, v FROM settings')->fetchAll() as $r) $cache[$r['k']] = $r['v'];
        } catch (PDOException $e) {
            // ตาราง settings ยังไม่ถูกสร้าง
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function set_setting(string $key, ?string $value): void
{
    q('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
}

function allow_register(): bool
{
    global $CFG;
    $v = setting('allow_register');
    return $v === null ? (bool)($CFG['allow_register'] ?? true) : $v === '1';
}

// URL สาธารณะของระบบ (ใช้เป็น redirect URI ของ Google) เช่น https://circles.example.com/
function public_base(): string
{
    $u = setting('public_url');
    if ($u) return rtrim($u, '/') . '/';
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE;
}

function google_enabled(): bool
{
    return (bool)(setting('google_client_id') && setting('google_client_secret'));
}

function google_redirect_uri(): string
{
    return public_base() . 'google.php';
}

function http_json(string $url, ?array $post = null): ?array
{
    $headers = "Accept: application/json\r\n";
    $opts = ['http' => ['method' => $post ? 'POST' : 'GET', 'timeout' => 10, 'ignore_errors' => true]];
    if ($post !== null) {
        $headers .= "Content-Type: application/x-www-form-urlencoded\r\n";
        $opts['http']['content'] = http_build_query($post);
    }
    $opts['http']['header'] = $headers;
    $raw = @file_get_contents($url, false, stream_context_create($opts));
    if ($raw === false) return null;
    $j = json_decode($raw, true);
    return is_array($j) ? $j : null;
}

function login_as(array $u): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    q('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$u['id']]);
}

function google_button(string $label = 'เข้าสู่ระบบด้วย Google'): string
{
    if (!google_enabled()) return '';
    return '<a class="btn gbtn wide" href="' . e(BASE . 'google.php') . '"><svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>' . e($label) . '</a>';
}

const TICKET_CATS = [
    'bug'     => 'ใช้งานไม่ได้ หรือมีข้อผิดพลาด',
    'account' => 'บัญชีและการเข้าสู่ระบบ',
    'abuse'   => 'แจ้งพฤติกรรมไม่เหมาะสม',
    'idea'    => 'ข้อเสนอแนะ',
    'other'   => 'อื่น ๆ',
];

const TICKET_STATUS = [
    'open'     => ['รอแอดมินตอบ', 'st-open'],
    'answered' => ['แอดมินตอบแล้ว', 'st-ans'],
    'closed'   => ['ปิดเรื่องแล้ว', 'st-closed'],
];

// ---------- หน้าตา ----------
function icon(string $name): string
{
    $p = [
        'home'    => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
        'chat'    => '<path d="M4 5h16v11H9l-5 4z"/>',
        'user'    => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
        'help'    => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14"/><circle cx="12" cy="17.5" r=".6" fill="currentColor"/>',
        'shield'  => '<path d="M12 3l8 3v6c0 4.5-3.4 8.2-8 9-4.6-.8-8-4.5-8-9V6z"/>',
        'logout'  => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>',
        'circles' => '<circle cx="9" cy="12" r="6"/><circle cx="15" cy="12" r="6"/>',
        'bell'    => '<path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0"/>',
        'search'  => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'users'   => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6.5 6.5 0 0 1 3.5 6"/>',
        'x'       => '<path d="M6 6l12 12M18 6 6 18"/>',
        'plus'    => '<path d="M12 5v14M5 12h14"/>',
        'box'     => '<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/>',
    ][$name] ?? '';
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' . $p . '</svg>';
}

// หน้าตาของแต่ละเว็บ: /orbit ใช้แบบ Orbit, /circles ใช้แบบขาว (ตั้งใน config.php ช่อง flavor)
// $layout: false = มีแถบขวา, true = กว้างเต็ม (ไม่มีแถบขวา) ใช้กับหน้าข้อความและหลังบ้าน
function page_start(string $title, string $active = '', bool|string $layout = false): void
{
    is_orbit() ? page_start_orbit($title, $active, $layout) : page_start_white($title, $active, $layout);
}

function page_end(): void
{
    is_orbit() ? page_end_orbit() : page_end_white();
}

// ---------- หน้าตาแบบ Orbit (/orbit): อวกาศมืด 3 คอลัมน์ ----------
function page_start_orbit(string $title, string $active = '', bool|string $layout = false): void
{
    $u = me();
    $f = flash();
    $b = $u ? badges($u) : [];
    $wide = $layout === true;
    $GLOBALS['__wide'] = $wide;
    $nav = [
        ['home', 'หน้าแรก', url('home'), 'home', 0],
        ['blackbox', 'Black Box', url('blackbox'), 'box', 0],
        ['people', 'ค้นหาคน', url('people'), 'search', 0],
        ['notifications', 'แจ้งเตือน', url('notifications'), 'bell', $b['notifications'] ?? 0],
        ['messages', 'ข้อความ', url('messages'), 'chat', $b['messages'] ?? 0],
        ['friends', 'เพื่อน', url('friends'), 'users', $b['friends'] ?? 0],
        ['circles', 'วงของฉัน', url('circles'), 'circles', 0],
        ['profile', 'โปรไฟล์', $u ? profile_url($u['username']) : '#', 'user', 0],
        ['support', 'แจ้งปัญหา', url('support'), 'help', $b['support'] ?? 0],
    ];
    if ($u && $u['role'] === 'admin') $nav[] = ['admin', 'หลังบ้าน', url('admin'), 'shield', $b['admin'] ?? 0];
    $badge = fn(int $n) => $n ? '<b class="badge">' . ($n > 99 ? '99+' : $n) . '</b>' : '';
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= e($title) ?> · CircleS Orbit</title>
<link rel="icon" href="<?= e(BASE) ?>assets/favicon.svg" type="image/svg+xml">
<link rel="icon" href="<?= e(BASE) ?>assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="<?= e(BASE) ?>assets/apple-touch-icon.png">
<link rel="manifest" href="<?= e(BASE) ?>manifest.webmanifest">
<meta name="theme-color" content="#05070e">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&family=Space+Grotesk:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap">
<link rel="stylesheet" href="<?= e(BASE) ?>assets/app.css?v=<?= ASSET_V ?>">
<link rel="stylesheet" href="<?= e(BASE) ?>assets/orbit.css?v=<?= ASSET_V ?>">
</head>
<body class="orbit <?= $u ? 'in' : 'out' ?> pg-<?= e($active !== '' ? $active : 'other') ?> lay-<?= $wide ? 'wide' : 'std' ?>">
<?php if ($u): ?>
<div class="o-shell<?= $wide ? ' wide' : '' ?>">
<aside class="o-left" aria-label="เมนูหลัก">
  <div class="glass o-navbox">
    <a class="o-brand" href="<?= e(url('home')) ?>" aria-label="CircleS หน้าแรก"><span class="o-logo"><?= logo(34) ?></span><span><span class="o-word">CircleS</span><span class="o-tag">ORBIT · ออนไลน์</span></span></a>
    <nav class="o-nav">
      <?php foreach ($nav as [$key, $label, $href, $ic, $count]): ?>
      <a class="o-nav-btn<?= $active === $key ? ' on' : '' ?>" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><span class="ic"><?= icon($ic) ?></span><span class="lb"><?= e($label) ?></span><?= $badge((int)$count) ?></a>
      <?php endforeach; ?>
    </nav>
    <a class="o-launch" href="<?= e(url('home')) ?>#compose" data-open="#compose-dlg" aria-haspopup="dialog"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M4 12l16-8-6 16-2-6z"/></svg><span>โพสต์</span></a>
  </div>
  <?php
    $myPosts = (int)q('SELECT COUNT(*) FROM posts WHERE author_id = ? AND deleted_at IS NULL', [$u['id']])->fetchColumn();
    $myCircles = (int)q('SELECT COUNT(*) FROM circles WHERE owner_id = ?', [$u['id']])->fetchColumn();
    $myFriends = (int)q("SELECT COUNT(*) FROM friendships WHERE (requester_id = ? OR addressee_id = ?) AND status = 'accepted'", [$u['id'], $u['id']])->fetchColumn();
  ?>
  <div class="glass o-me">
    <a class="o-me-who" href="<?= e(profile_url($u['username'])) ?>"><?= avatar($u, 42) ?><span><b><?= e($u['display_name']) ?></b><small>@<?= e($u['username']) ?></small></span></a>
    <div class="o-stats">
      <span><b><?= $myPosts ?></b><small>โพสต์</small></span>
      <span><b><?= $myCircles ?></b><small>วง</small></span>
      <span><b class="hl"><?= $myFriends ?></b><small>เพื่อน</small></span>
    </div>
    <div class="o-me-links">
      <a href="<?= e(url('edit')) ?>">ตั้งค่า</a>
      <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button type="submit">ออกจากระบบ</button></form>
    </div>
  </div>
</aside>
<main class="main o-center">
  <header class="glass o-mhead">
    <a class="o-brand" href="<?= e(url('home')) ?>" aria-label="CircleS หน้าแรก"><span class="o-logo"><?= logo(30) ?></span><span><span class="o-word">CircleS</span><span class="o-tag">ORBIT</span></span></a>
    <div class="o-mhead-r">
      <a class="o-round" href="<?= e(url('people')) ?>" aria-label="ค้นหาคน"><?= icon('search') ?></a>
      <details class="o-mmenu">
        <summary aria-label="เมนูบัญชี"><?= avatar($u, 34) ?></summary>
        <div class="o-menu">
          <a href="<?= e(profile_url($u['username'])) ?>"><b><?= e($u['display_name']) ?></b><small>@<?= e($u['username']) ?></small></a>
          <a href="<?= e(url('friends')) ?>">เพื่อน<?= $badge((int)($b['friends'] ?? 0)) ?></a>
          <a href="<?= e(url('circles')) ?>">วงของฉัน</a>
          <a href="<?= e(url('edit')) ?>">ตั้งค่า</a>
          <a href="<?= e(url('support')) ?>">แจ้งปัญหา<?= $badge((int)($b['support'] ?? 0)) ?></a>
          <?php if ($u['role'] === 'admin'): ?><a href="<?= e(url('admin')) ?>">หลังบ้าน<?= $badge((int)($b['admin'] ?? 0)) ?></a><?php endif; ?>
          <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button type="submit">ออกจากระบบ</button></form>
        </div>
      </details>
    </div>
  </header>
<?php else: ?>
<div class="o-shell out">
<main class="main o-center">
<?php endif; ?>
<?php if ($f): ?><div class="flash <?= e($f[0]) ?>" role="status"><?= nl2br(e($f[1])) ?></div><?php endif;
    $GLOBALS['__nav'] = $nav;
    $GLOBALS['__active'] = $active;
}

function page_end_orbit(): void
{
    $u = me();
    echo '</main>';
    if ($u && empty($GLOBALS['__wide'])) {
        $uid = (int)$u['id'];
        $signals = q('SELECT n.type, n.created_at, n.post_id, n.read_at, a.display_name FROM notifications n JOIN users a ON a.id = n.actor_id WHERE n.user_id = ? ORDER BY n.id DESC LIMIT 4', [$uid])->fetchAll();
        $sigText = ['like' => 'ถูกใจโพสต์ของคุณ', 'comment' => 'แสดงความเห็นในโพสต์ของคุณ', 'tag' => 'แท็กคุณในโพสต์', 'event' => 'ชวนคุณไปนัด', 'friend_request' => 'ขอเป็นเพื่อนกับคุณ', 'friend_accept' => 'ตอบรับเป็นเพื่อนแล้ว'];
        $sigIcon = ['like' => 'heart', 'comment' => 'comment', 'tag' => 'ring', 'event' => 'ring', 'friend_request' => 'ring', 'friend_accept' => 'ring'];
        $sugg = suggest_people($uid, 4);
        $circles = my_circles($uid);
        $openT = $u['role'] === 'admin' ? (int)q("SELECT COUNT(*) FROM tickets WHERE status = 'open'")->fetchColumn() : 0;
        ?>
<aside class="o-right side" aria-label="สัญญาณและคำแนะนำ">
  <form method="get" action="<?= e(url('people')) ?>" class="glass o-search" role="search">
    <?php if (!pretty_urls()): ?><input type="hidden" name="p" value="people"><?php endif; ?>
    <label for="side-q" class="sr">ค้นหาคน</label>
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
    <input id="side-q" name="q" placeholder="ค้นหาคน หรือ @ชื่อผู้ใช้">
  </form>

  <section class="glass o-panel">
    <div class="o-panel-h"><span class="pulse" aria-hidden="true"></span><h2>สัญญาณ</h2><a class="o-mono-tag" href="<?= e(url('notifications')) ?>">ดูทั้งหมด</a></div>
    <?php if (!$signals): ?><p class="muted small">ยังไม่มีความเคลื่อนไหว</p><?php endif; ?>
    <?php foreach ($signals as $sg): ?>
    <a class="o-signal<?= $sg['read_at'] ? '' : ' new' ?>" href="<?= e($sg['type'] === 'friend_request' ? url('friends') : ($sg['post_id'] ? post_url((int)$sg['post_id']) : url('notifications'))) ?>">
      <span class="o-sig-ic t-<?= e($sg['type']) ?>"><?= post_icon($sigIcon[$sg['type']] ?? 'ring') ?></span>
      <span><span class="o-sig-t"><b><?= e($sg['display_name']) ?></b> <?= e($sigText[$sg['type']] ?? '') ?></span><small class="mono"><?= e(ago($sg['created_at'])) ?></small></span>
    </a>
    <?php endforeach; ?>
  </section>

  <?php if ($sugg): ?>
  <section class="glass o-panel">
    <div class="o-panel-h"><span class="o-compass" aria-hidden="true">✦</span><h2>แนะนำให้รู้จัก</h2><span class="o-mono-tag dim">แนะนำ</span></div>
    <?php foreach ($sugg as $s): ?>
    <div class="o-sugg">
      <a class="who" href="<?= e(profile_url($s['username'])) ?>"><?= avatar($s, 38) ?><span><b><?= e($s['display_name']) ?><?= $s['is_private'] ? ' ' . lock_icon() : '' ?></b><small class="mono"><?= (int)$s['mutual'] ? 'รู้จักร่วม ' . (int)$s['mutual'] . ' คน' : '@' . e($s['username']) ?></small></span></a>
      <?php if ($s['is_private']): ?>
        <?= friend_button($s, $u) ?>
      <?php elseif ($circles): ?>
        <?= act_form('member_add', ['user' => $s['id'], 'circle' => $circles[0]['id']], '<button class="o-sync" type="submit" title="ใส่ในวง ' . e($circles[0]['name']) . '">+ ใส่วง</button>', 'inline-form') ?>
      <?php else: ?>
        <a class="o-sync" href="<?= e(url('circles')) ?>">สร้างวง</a>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
    <a class="o-mono-tag more" href="<?= e(url('people')) ?>">ค้นหาคนทั้งหมด →</a>
  </section>
  <?php endif; ?>

  <?php if ($u['role'] === 'admin'): ?>
  <section class="glass o-panel">
    <div class="o-panel-h"><h2>หลังบ้าน</h2></div>
    <a class="o-signal" href="<?= e(url('admin_tickets', ['s' => 'open'])) ?>"><span class="o-sig-ic"><?= icon('help') ?></span><span><span class="o-sig-t"><b><?= $openT ?> เรื่อง</b> รอแอดมินตอบ</span></span></a>
    <a class="o-signal" href="<?= e(url('admin')) ?>"><span class="o-sig-ic"><?= icon('shield') ?></span><span><span class="o-sig-t"><b>จัดการผู้ใช้</b></span><small>บทบาท ระงับ รีเซ็ตรหัสผ่าน</small></span></a>
  </section>
  <?php endif; ?>
  <p class="side-foot">CircleS · <a href="<?= e(url('support')) ?>">แจ้งปัญหา</a></p>
</aside>
<?php
    }
    echo '</div>';
    if ($u) {
        $b = badges($u);
        $active = $GLOBALS['__active'] ?? '';
        $items = [
            ['home', 'หน้าแรก', url('home'), 'home', 0],
            ['notifications', 'สัญญาณ', url('notifications'), 'bell', $b['notifications'] + $b['friends']],
            ['post', 'โพสต์', url('home') . '#compose', 'plus', 0],
            ['messages', 'ข้อความ', url('messages'), 'chat', $b['messages']],
            ['profile', 'ฉัน', profile_url($u['username']), 'user', 0],
        ];
        echo '<nav class="o-bottom" aria-label="เมนูด้านล่าง">';
        foreach ($items as [$k, $l, $h, $ic, $n]) {
            $isPost = $k === 'post';
            echo '<a class="o-bottom-btn' . ($active === $k ? ' on' : '') . ($isPost ? ' post' : '') . '" href="' . e($h) . '"' . ($isPost ? ' data-open="#compose-dlg" aria-haspopup="dialog"' : '') . ($active === $k ? ' aria-current="page"' : '') . '>'
                . '<span class="ic">' . icon($ic) . ($n ? '<b class="badge">' . ($n > 99 ? '99+' : (int)$n) . '</b>' : '') . '</span><span>' . e($l) . '</span></a>';
        }
        echo '</nav>';
        ?>
<dialog id="compose-dlg" class="dlg glass" aria-labelledby="compose-dlg-t">
  <div class="dlg-head"><h2 id="compose-dlg-t">โพสต์ใหม่</h2><button class="icon-btn" type="button" data-close aria-label="ปิด" title="ปิด (Esc)"><?= icon('x') ?></button></div>
  <?= compose_form($u, 'dlg') ?>
</dialog>
<?php
    }
    ?>
<script src="<?= e(BASE) ?>assets/app.js?v=<?= ASSET_V ?>" defer></script>
</body>
</html><?php
}


// ---------- หน้าตาแบบขาว (/circles): แถบเมนูลอยด้านบน ----------
function page_start_white(string $title, string $active = '', bool|string $layout = false): void
{
    $u = me();
    $f = flash();
    $b = $u ? badges($u) : [];
    $bento = $layout === 'bento';
    $wide = $layout === true || $bento;
    $GLOBALS['__wide'] = $wide;
    $nav = [
        ['home', 'หน้าแรก', url('home'), 'home', 0],
        ['people', 'ค้นหาคน', url('people'), 'search', 0],
        ['notifications', 'แจ้งเตือน', url('notifications'), 'bell', $b['notifications'] ?? 0],
        ['messages', 'ข้อความ', url('messages'), 'chat', $b['messages'] ?? 0],
        ['friends', 'เพื่อน', url('friends'), 'users', $b['friends'] ?? 0],
        ['circles', 'วงของฉัน', url('circles'), 'circles', 0],
        ['profile', 'โปรไฟล์', $u ? profile_url($u['username']) : '#', 'user', 0],
        ['support', 'แจ้งปัญหา', url('support'), 'help', $b['support'] ?? 0],
    ];
    if ($u && $u['role'] === 'admin') $nav[] = ['admin', 'หลังบ้าน', url('admin'), 'shield', $b['admin'] ?? 0];
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · CircleS</title>
<link rel="icon" href="<?= e(BASE) ?>assets/favicon.svg" type="image/svg+xml">
<link rel="icon" href="<?= e(BASE) ?>assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="<?= e(BASE) ?>assets/apple-touch-icon.png">
<link rel="manifest" href="<?= e(BASE) ?>manifest.webmanifest">
<meta name="theme-color" content="#F4F7F6">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700;800&family=Sora:wght@600;700&display=swap">
<link rel="stylesheet" href="<?= e(BASE) ?>assets/app.css?v=<?= ASSET_V ?>">
</head>
<body class="<?= $u ? 'in' : 'out' ?> pg-<?= e($active !== '' ? $active : 'other') ?> lay-<?= $bento ? 'bento' : ($wide ? 'wide' : 'std') ?>">
<div class="app<?= $u ? ' bento-app' : '' ?>">
<?php if ($u): ?>
<header class="topbar">
  <a class="tb-brand" href="<?= e(url('home')) ?>" aria-label="CircleS หน้าแรก"><?= logo(30) ?><span>CircleS</span></a>
  <nav class="tb-nav" aria-label="เมนูหลัก">
    <?php foreach ($nav as [$key, $label, $href, $ic, $count]): if ($key === 'people' || $key === 'support') continue; ?>
    <a class="tb-link<?= $active === $key ? ' on' : '' ?>" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><span class="ic"><?= icon($ic) ?><?php if ($count): ?><b class="badge"><?= (int)$count > 99 ? '99+' : (int)$count ?></b><?php endif; ?></span><span class="lb"><?= e($label) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="tb-right">
    <a class="tb-round<?= $active === 'people' ? ' on' : '' ?>" href="<?= e(url('people')) ?>" aria-label="ค้นหาคน" title="ค้นหาคน"><?= icon('search') ?></a>
    <a class="tb-post" href="<?= e(url('home')) ?>#compose" data-open="#compose-dlg" aria-haspopup="dialog"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg><span>โพสต์</span></a>
    <details class="tb-me">
      <summary aria-label="บัญชีของฉัน"><?= avatar($u, 36) ?></summary>
      <div class="tb-menu">
        <a href="<?= e(profile_url($u['username'])) ?>"><b><?= e($u['display_name']) ?></b><small>@<?= e($u['username']) ?></small></a>
        <a href="<?= e(url('edit')) ?>">แก้ไขโปรไฟล์</a>
        <a href="<?= e(url('support')) ?>">แจ้งปัญหา</a>
        <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button type="submit">ออกจากระบบ</button></form>
      </div>
    </details>
  </div>
</header>
<?php endif; ?>
<?php if ($u): ?>
<dialog id="compose-dlg" class="dlg" aria-labelledby="compose-dlg-t">
  <div class="dlg-head"><h2 id="compose-dlg-t">สร้างโพสต์</h2><button class="icon-btn" type="button" data-close aria-label="ปิด" title="ปิด (Esc)"><?= icon('x') ?></button></div>
  <?= compose_form($u, 'dlg') ?>
</dialog>
<?php endif; ?>
<main class="main">
<?php if ($f): ?><div class="flash <?= e($f[0]) ?>" role="status"><?= nl2br(e($f[1])) ?></div><?php endif;
}

function page_end_white(): void
{
    $u = me();
    echo '</main>';
    if ($u && empty($GLOBALS['__wide'])) {
        $sugg = q("SELECT id, username, display_name, avatar_path FROM users WHERE status = 'active' AND id <> ? ORDER BY last_login_at IS NULL, last_login_at DESC LIMIT 5", [$u['id']])->fetchAll();
        $openT = $u['role'] === 'admin' ? q("SELECT COUNT(*) FROM tickets WHERE status = 'open'")->fetchColumn() : 0;
        ?>
<aside class="side" aria-label="แถบข้าง">
  <form method="get" action="<?= e(url('people')) ?>" class="side-search" role="search">
    <?php if (!pretty_urls()): ?><input type="hidden" name="p" value="people"><?php endif; ?>
    <label for="side-q" class="sr">ค้นหาคน</label>
    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
    <input id="side-q" name="q" placeholder="ค้นหาคน">
  </form>
  <?php if ($u['role'] === 'admin'): ?>
  <section class="widget">
    <h2>หลังบ้าน</h2>
    <a class="w-row" href="<?= e(url('admin_tickets', ['s' => 'open'])) ?>"><span><b><?= (int)$openT ?> เรื่อง</b><small>รอแอดมินตอบ</small></span><span class="w-go">เปิดดู</span></a>
    <a class="w-row" href="<?= e(url('admin')) ?>"><span><b>จัดการผู้ใช้</b><small>บทบาท ระงับ รีเซ็ตรหัสผ่าน</small></span><span class="w-go">เปิดดู</span></a>
  </section>
  <?php endif; ?>
  <section class="widget">
    <h2>คนในระบบ</h2>
    <?php if (!$sugg): ?><p class="muted w-pad">ยังไม่มีผู้ใช้คนอื่น</p><?php endif; ?>
    <?php foreach ($sugg as $s): ?>
    <div class="w-row">
      <a class="who" href="<?= e(profile_url($s['username'])) ?>"><?= avatar($s, 40) ?><span><b><?= e($s['display_name']) ?></b><small>@<?= e($s['username']) ?></small></span></a>
      <a class="btn small dark" href="<?= e(url('messages', ['with' => $s['username']])) ?>">ทักทาย</a>
    </div>
    <?php endforeach; ?>
    <a class="w-more" href="<?= e(url('people')) ?>">ดูทั้งหมด</a>
  </section>
  <p class="side-foot">CircleS · ต้นแบบ · <a href="<?= e(url('support')) ?>">แจ้งปัญหา</a></p>
</aside>
<?php
    }
    ?>
</div>
<script src="<?= e(BASE) ?>assets/app.js?v=<?= ASSET_V ?>" defer></script>
</body>
</html><?php
}

function logo(int $w = 40): string
{
    return '<svg width="' . $w . '" height="' . $w . '" viewBox="0 0 120 120" aria-hidden="true"><path d="M97.42 53.4A38 38 0 1 1 73.0 24.29" fill="none" stroke="currentColor" stroke-width="13" stroke-linecap="round"/><circle cx="89.11" cy="35.57" r="7.5" fill="currentColor"/></svg>';
}

function status_tag(string $status): string
{
    [$label, $cls] = TICKET_STATUS[$status] ?? [$status, ''];
    return '<span class="tag ' . $cls . '">' . e($label) . '</span>';
}

require __DIR__ . '/lib_posts.php';
