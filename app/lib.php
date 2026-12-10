<?php
declare(strict_types=1);

// ---------- ค่าตั้งต้น ----------
if (!is_file(__DIR__ . '/config.php')) {
    http_response_code(500);
    exit('ยังไม่มีไฟล์ config.php บนเซิร์ฟเวอร์');
}
$CFG = require __DIR__ . '/config.php';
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

function url(string $page, array $params = []): string
{
    return BASE . '?' . http_build_query(['p' => $page] + $params);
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
    $colors = ['#7A4E2D', '#1E9E80', '#C99300', '#E2684A', '#2B6FD6', '#8A5FBF', '#B5533C', '#1F8A8A'];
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
    ];
    if ($u['role'] === 'admin') {
        $b['admin'] = (int)q("SELECT COUNT(*) FROM tickets WHERE admin_unread = 1 AND status <> 'closed'")->fetchColumn();
    }
    return $b;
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
    ][$name] ?? '';
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">' . $p . '</svg>';
}

function page_start(string $title, string $active = ''): void
{
    $u = me();
    $f = flash();
    $b = $u ? badges($u) : [];
    $nav = [
        ['home', 'หน้าแรก', url('home'), 'home', 0],
        ['messages', 'ข้อความ', url('messages'), 'chat', $b['messages'] ?? 0],
        ['profile', 'โปรไฟล์', $u ? url('profile', ['u' => $u['username']]) : '#', 'user', 0],
        ['support', 'แจ้งปัญหา', url('support'), 'help', $b['support'] ?? 0],
    ];
    if ($u && $u['role'] === 'admin') $nav[] = ['admin', 'หลังบ้าน', url('admin'), 'shield', $b['admin'] ?? 0];
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · CircleS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="<?= e(BASE) ?>assets/app.css?v=2">
</head>
<body class="<?= $u ? 'in' : 'out' ?>">
<div class="app">
<?php if ($u): ?>
<nav class="rail" aria-label="เมนูหลัก">
  <a class="brand" href="<?= e(url('home')) ?>"><?= logo() ?><span>CircleS</span></a>
  <?php foreach ($nav as [$key, $label, $href, $ic, $count]): ?>
  <a class="nv<?= $active === $key ? ' on' : '' ?>" href="<?= e($href) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span><?php if ($count): ?><b class="badge"><?= (int)$count ?></b><?php endif; ?></a>
  <?php endforeach; ?>
  <form method="post" action="<?= e(url('logout')) ?>" class="out-form"><?= csrf_field() ?><button class="nv" type="submit"><?= icon('logout') ?><span>ออกจากระบบ</span></button></form>
</nav>
<?php endif; ?>
<main class="main">
<?php if ($f): ?><div class="flash <?= e($f[0]) ?>" role="status"><?= nl2br(e($f[1])) ?></div><?php endif;
}

function page_end(): void
{
    ?></main>
</div>
<script src="<?= e(BASE) ?>assets/app.js?v=2" defer></script>
</body>
</html><?php
}

function logo(int $w = 40): string
{
    return '<svg width="' . $w . '" height="' . round($w * 36 / 44) . '" viewBox="0 0 44 36" aria-hidden="true"><circle cx="15" cy="19" r="12" fill="none" stroke="#7A4E2D" stroke-width="3.2"/><circle cx="27" cy="15" r="9" fill="none" stroke="#F2B705" stroke-width="3.2"/><circle cx="35" cy="23" r="6" fill="none" stroke="#3CCFAE" stroke-width="3.2"/></svg>';
}

function status_tag(string $status): string
{
    [$label, $cls] = TICKET_STATUS[$status] ?? [$status, ''];
    return '<span class="tag ' . $cls . '">' . e($label) . '</span>';
}
