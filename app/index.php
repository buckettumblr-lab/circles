<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';

// ตัวเลือกหน้า (page router)
//   /circles/                -> หน้าแรก (ฟีด)
//   /circles/username        -> โปรไฟล์และโพสต์ของคนนั้น
//   /circles/post/12         -> โพสต์เดียวพร้อมความเห็น
//   /circles/messages ฯลฯ    -> หน้าอื่นตาม ROUTE_PAGES ใน lib.php
//   /circles/?p=...          -> แบบเดิม ใช้ได้เสมอแม้ยังไม่เปิด rewrite

$pages = array_merge(array_keys(ROUTE_PAGES), ['profile', 'post']);

$uriPath = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$path = str_starts_with($uriPath, BASE) ? substr($uriPath, strlen(BASE)) : '';
$path = trim($path, '/');

if ($path === '' || $path === 'index.php') {
    $p = (string)($_GET['p'] ?? 'home');
    if (!in_array($p, $pages, true)) $p = 'home';
    // เปิด rewrite แล้ว: ลิงก์แบบเดิมพาไปที่อยู่ใหม่
    if (pretty_urls() && isset($_GET['p']) && !is_post()) {
        $params = $_GET;
        unset($params['p']);
        header('Location: ' . url($p, $params), true, 301);
        exit;
    }
} else {
    // มาถึงตรงนี้ได้แปลว่าเว็บเซิร์ฟเวอร์ส่งทุกที่อยู่มาที่ index.php แล้ว
    if (!pretty_urls()) {
        try { set_setting('pretty_urls', '1'); } catch (PDOException $e) { /* ตาราง settings ยังไม่มี */ }
    }
    if ($path === '__ping') {
        header('Content-Type: text/plain');
        exit('ok');
    }
    $byPath = array_flip(ROUTE_PAGES);
    if (preg_match('#^post/([0-9]{1,18})$#', $path, $m)) {
        $p = 'post';
        $_GET['id'] = $m[1];
    } elseif (isset($byPath[$path])) {
        $p = $byPath[$path];
    } elseif (preg_match('/^@?([A-Za-z0-9_]{3,30})$/', $path, $m)) {
        $p = 'profile';
        $_GET['u'] = strtolower($m[1]);
    } else {
        not_found();
    }
}

$GLOBALS['__page'] = $p;
require __DIR__ . '/pages/' . $p . '.php';
