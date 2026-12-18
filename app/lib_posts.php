<?php
declare(strict_types=1);
defined('BASE') || exit;

// ---------- โพสต์ วง ความเห็น ----------

const CIRCLE_COLORS = ['#2FB394', '#157F66', '#3A9E8C', '#178A85', '#5BC8AC', '#0F6E5A'];
const POST_MAX_IMAGES = 4;

// เงื่อนไข "ผู้ใช้ $uid เห็นโพสต์ p นี้ได้" (ต้อง JOIN users au ON au.id = p.author_id)
//   โพสต์สาธารณะของบัญชีส่วนตัว เห็นเฉพาะเพื่อน และคนที่เจ้าของใส่ไว้ในวงของเขา
//   โพสต์ที่ส่งถึงวงหรือถึงตัวเราโดยตรง เห็นได้เสมอ (เจ้าของเลือกเอง)
function vis_sql(int $uid): array
{
    $close = "(EXISTS (SELECT 1 FROM friendships f WHERE f.status = 'accepted' AND ((f.requester_id = au.id AND f.addressee_id = ?) OR (f.addressee_id = au.id AND f.requester_id = ?)))
            OR EXISTS (SELECT 1 FROM circle_members cmo JOIN circles co ON co.id = cmo.circle_id WHERE co.owner_id = au.id AND cmo.member_id = ?))";
    $sql = "p.deleted_at IS NULL AND (p.expires_at IS NULL OR p.expires_at > NOW()) AND au.status = 'active' AND (
        p.author_id = ?
        OR (p.visibility = 'public' AND (au.is_private = 0 OR $close))
        OR (p.visibility = 'friends' AND $close)
        OR EXISTS (SELECT 1 FROM post_audience_circles pac JOIN circle_members cm ON cm.circle_id = pac.circle_id WHERE pac.post_id = p.id AND cm.member_id = ?)
        OR EXISTS (SELECT 1 FROM post_audience_users pau WHERE pau.post_id = p.id AND pau.user_id = ?))";
    return [$sql, array_fill(0, 9, $uid)];
}

// ---------- เพื่อน และบัญชีส่วนตัว ----------
// ความสัมพันธ์ระหว่างฉันกับอีกคน: self, friends, sent (ฉันขอไปแล้ว), received (เขาขอมา), none
function relation(int $me, int $other): string
{
    if ($me === $other) return 'self';
    $r = q('SELECT requester_id, status FROM friendships WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)', [$me, $other, $other, $me])->fetch();
    if (!$r) return 'none';
    if ($r['status'] === 'accepted') return 'friends';
    return (int)$r['requester_id'] === $me ? 'sent' : 'received';
}

// เจ้าของ $u ใส่ $viewer ไว้ในวงของตัวเองหรือไม่
function in_their_circles(int $ownerId, int $viewer): bool
{
    return (bool)q('SELECT 1 FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ? AND cm.member_id = ? LIMIT 1', [$ownerId, $viewer])->fetch();
}

// ดูข้อมูลโปรไฟล์ได้ไหม: บัญชีสาธารณะ, ตัวเอง, เพื่อน, คนที่เจ้าของใส่ไว้ในวง, ผู้ดูแลระบบ
function can_view_profile(array $u, array $viewer): bool
{
    if (empty($u['is_private']) || (int)$u['id'] === (int)$viewer['id'] || $viewer['role'] === 'admin') return true;
    return relation((int)$viewer['id'], (int)$u['id']) === 'friends' || in_their_circles((int)$u['id'], (int)$viewer['id']);
}

// ปุ่มเพื่อนตามความสัมพันธ์ ใช้ได้ทุกหน้า
function friend_button(array $u, array $me, bool $small = true): string
{
    $rel = relation((int)$me['id'], (int)$u['id']);
    $cls = 'btn' . ($small ? ' small' : '');
    return match ($rel) {
        'self' => '',
        'friends' => '<span class="tag st-ok">เพื่อน</span>',
        'sent' => act_form('friend_cancel', ['user' => $u['id']], '<button class="' . $cls . '" type="submit" title="กดเพื่อยกเลิกคำขอ">ส่งคำขอแล้ว</button>', 'inline-form'),
        'received' => act_form('friend_accept', ['user' => $u['id']], '<button class="' . $cls . ' primary" type="submit">ตอบรับเป็นเพื่อน</button>', 'inline-form'),
        default => act_form('friend_request', ['user' => $u['id']], '<button class="' . $cls . ' primary" type="submit">ขอเป็นเพื่อน</button>', 'inline-form'),
    };
}

// คนใกล้ชิด: ตัวเอง แอดมิน เพื่อน หรือคนที่เจ้าของใส่ไว้ในวง (ใช้กับข้อมูลที่ตั้งให้ "เพื่อน" เห็น)
function is_close(array $u, array $viewer): bool
{
    if ((int)$u['id'] === (int)$viewer['id'] || $viewer['role'] === 'admin') return true;
    return relation((int)$viewer['id'], (int)$u['id']) === 'friends' || in_their_circles((int)$u['id'], (int)$viewer['id']);
}

// ข้อมูลเพิ่มเติมช่องนี้แสดงให้ผู้ชมคนนี้ได้ไหม (public / friends / me)
function field_visible(array $u, string $field, array $viewer): bool
{
    if (empty($u[$field])) return false;
    $vis = $u[$field . '_vis'] ?? 'public';
    if ((int)$u['id'] === (int)$viewer['id']) return true;
    if ($vis === 'me') return false;
    if ($vis === 'friends') return is_close($u, $viewer);
    return true;
}

// เพื่อนร่วมของสองคน
function mutual_friends(int $a, int $b, int $limit = 3): array
{
    $fr = "SELECT IF(requester_id = ?, addressee_id, requester_id) AS fid FROM friendships WHERE (requester_id = ? OR addressee_id = ?) AND status = 'accepted'";
    $rows = q("SELECT u.id, u.username, u.display_name, u.avatar_path FROM users u
               WHERE u.status = 'active' AND u.id IN ($fr) AND u.id IN ($fr) ORDER BY u.display_name", [$a, $a, $a, $b, $b, $b])->fetchAll();
    return ['n' => count($rows), 'list' => array_slice($rows, 0, $limit)];
}

const COVER_THEMES = [
    'nebula' => ['เนบิวลา', 'radial-gradient(circle at 20% 30%,rgba(45,212,191,.45),transparent 55%),radial-gradient(circle at 80% 20%,rgba(168,85,247,.5),transparent 55%),linear-gradient(135deg,#0b1328,#160f2e)'],
    'aurora' => ['แสงเหนือ', 'radial-gradient(ellipse at 30% 100%,rgba(52,211,153,.55),transparent 60%),radial-gradient(ellipse at 70% 0%,rgba(56,189,248,.45),transparent 60%),linear-gradient(160deg,#03131a,#062a2a)'],
    'sunset' => ['ดาวแดง', 'radial-gradient(circle at 75% 35%,rgba(251,146,60,.55),transparent 50%),radial-gradient(circle at 20% 80%,rgba(244,63,94,.45),transparent 55%),linear-gradient(135deg,#1a0b16,#2a0f1a)'],
    'ocean'  => ['ห้วงน้ำเงิน', 'radial-gradient(circle at 30% 30%,rgba(59,130,246,.5),transparent 55%),radial-gradient(circle at 80% 70%,rgba(45,212,191,.35),transparent 55%),linear-gradient(135deg,#050d24,#0a1a3a)'],
    'violet' => ['กาแล็กซีม่วง', 'radial-gradient(circle at 60% 40%,rgba(168,85,247,.6),transparent 55%),radial-gradient(circle at 15% 85%,rgba(236,72,153,.35),transparent 55%),linear-gradient(135deg,#0e0820,#1d0b33)'],
    'gold'   => ['ดาวทอง', 'radial-gradient(circle at 70% 30%,rgba(251,191,36,.5),transparent 50%),radial-gradient(circle at 25% 75%,rgba(45,212,191,.3),transparent 55%),linear-gradient(135deg,#120f05,#1f1a08)'],
];

function cover_style(array $u): string
{
    if (!empty($u['cover_path'])) return 'background-image:url(' . e(BASE . $u['cover_path']) . ');background-size:cover;background-position:center';
    $t = COVER_THEMES[$u['cover_theme'] ?? ''] ?? COVER_THEMES['nebula'];
    return 'background:' . $t[1];
}

function lock_icon(): string
{
    return '<svg class="lock" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-label="บัญชีส่วนตัว" role="img"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>';
}

// คนที่น่าจะรู้จัก: ยังไม่อยู่ในวงของฉัน ยังไม่เป็นเพื่อน/ยังไม่ได้ขอ เรียงตามจำนวนคนรู้จักร่วม
function suggest_people(int $uid, int $limit = 6): array
{
    return q("SELECT u.id, u.username, u.display_name, u.avatar_path, u.bio, u.is_private,
                (SELECT COUNT(DISTINCT c2.owner_id) FROM circles c2 JOIN circle_members m2 ON m2.circle_id = c2.id
                  WHERE m2.member_id = u.id AND c2.owner_id IN (SELECT cm.member_id FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ?)) AS mutual
              FROM users u
              WHERE u.status = 'active' AND u.id <> ?
                AND u.id NOT IN (SELECT cm.member_id FROM circle_members cm JOIN circles c ON c.id = cm.circle_id WHERE c.owner_id = ?)
                AND NOT EXISTS (SELECT 1 FROM friendships f WHERE (f.requester_id = ? AND f.addressee_id = u.id) OR (f.requester_id = u.id AND f.addressee_id = ?))
              ORDER BY mutual DESC, u.last_login_at IS NULL, u.last_login_at DESC, u.id DESC
              LIMIT ?", [$uid, $uid, $uid, $uid, $uid, $limit])->fetchAll();
}

function load_posts(int $uid, string $extraWhere = '1', array $extraParams = [], int $limit = 20, int $before = 0): array
{
    [$vis, $vp] = vis_sql($uid);
    $params = array_merge([$uid], $vp, $extraParams);
    $where = "$vis AND ($extraWhere)";
    if ($before > 0) {
        $where .= ' AND p.id < ?';
        $params[] = $before;
    }
    $params[] = $limit;
    $rows = q("SELECT p.*, au.username, au.display_name, au.avatar_path, au.role AS author_role,
                      EXISTS (SELECT 1 FROM likes l WHERE l.post_id = p.id AND l.user_id = ?) AS liked
               FROM posts p JOIN users au ON au.id = p.author_id
               WHERE $where ORDER BY p.id DESC LIMIT ?", $params)->fetchAll();
    if (!$rows) return [];
    $ids = array_column($rows, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $media = [];
    foreach (q("SELECT * FROM post_media WHERE post_id IN ($in) ORDER BY sort_order", $ids)->fetchAll() as $m) $media[$m['post_id']][] = $m;
    $aud = [];
    foreach (q("SELECT pac.post_id, c.name FROM post_audience_circles pac JOIN circles c ON c.id = pac.circle_id WHERE pac.post_id IN ($in) ORDER BY c.sort_order, c.name", $ids)->fetchAll() as $a) $aud[$a['post_id']][] = $a['name'];
    foreach ($rows as &$r) {
        $r['media'] = $media[$r['id']] ?? [];
        $r['circle_names'] = $aud[$r['id']] ?? [];
    }
    return $rows;
}

function load_post(int $uid, int $id): ?array
{
    $r = load_posts($uid, 'p.id = ?', [$id], 1);
    return $r[0] ?? null;
}

function my_circles(int $uid): array
{
    return q('SELECT c.*, (SELECT COUNT(*) FROM circle_members cm WHERE cm.circle_id = c.id) AS n
              FROM circles c WHERE c.owner_id = ? ORDER BY c.sort_order, c.name', [$uid])->fetchAll();
}

// ข้อความโพสต์: กันโค้ด แล้วทำ @ชื่อ และลิงก์ให้กดได้
function rich_text(string $s): string
{
    $h = e($s);
    $h = preg_replace_callback('~\bhttps?://[^\s<]+~u', function ($m) {
        $u = rtrim($m[0], '.,);:!?');
        $tail = substr($m[0], strlen($u));
        return '<a href="' . $u . '" target="_blank" rel="noopener nofollow ugc">' . $u . '</a>' . $tail;
    }, $h);
    $h = preg_replace_callback('/(^|[^A-Za-z0-9_\/])@([A-Za-z0-9_]{3,30})/u', function ($m) {
        return $m[1] . '<a class="mention" href="' . e(profile_url(strtolower($m[2]))) . '">@' . $m[2] . '</a>';
    }, $h);
    return nl2br($h, false);
}

function mentions(string $s): array
{
    preg_match_all('/(?:^|[^A-Za-z0-9_\/])@([A-Za-z0-9_]{3,30})/u', $s, $m);
    return array_values(array_unique(array_map('strtolower', $m[1])));
}

function notify(int $to, int $actor, string $type, ?int $postId = null, ?int $commentId = null): void
{
    if ($to === $actor) return;
    q('INSERT INTO notifications (user_id, actor_id, type, post_id, comment_id) VALUES (?,?,?,?,?)', [$to, $actor, $type, $postId, $commentId]);
}

// ระดับการมองเห็นของเว็บ /orbit
const ORBIT_LEVELS = [
    1 => ['me', '🔒', 'Only Me', 'เห็นคนเดียว (และคนที่แท็ก)'],
    2 => ['box', '📦', 'Black Box', 'คลังถาวรของวงที่เลือก ไม่ขึ้นฟีด'],
    3 => ['planet', '🔴', 'Planet', 'คนในวงที่เลือก ขึ้นฟีดตามปกติ'],
    4 => ['galaxy', '🟡', 'Galaxy', 'เพื่อนทั้งหมด และทุกคนในวงของคุณ'],
    5 => ['space', '🔵', 'Space', 'สาธารณะ ทุกคนเห็น'],
];

function audience_label(array $p, int $viewer): string
{
    if (is_orbit()) {
        $lv = ORBIT_LEVELS[(int)($p['level'] ?? 3)] ?? ORBIT_LEVELS[3];
        $label = $lv[1] . ' ' . $lv[2];
        if (in_array((int)$p['level'], [2, 3], true) && (int)$p['author_id'] === $viewer && $p['circle_names']) $label .= ' · ' . implode(', ', $p['circle_names']);
        return $label;
    }
    if ($p['visibility'] === 'public') return 'สาธารณะ';
    if ((int)$p['author_id'] === $viewer) {
        return $p['circle_names'] ? implode(', ', $p['circle_names']) : 'เฉพาะฉัน';
    }
    return 'เฉพาะวง';
}

function decay_text(string $expires): string
{
    $left = max(0, strtotime($expires) - time());
    return intdiv($left, 3600) . ' ชม. ' . str_pad((string)intdiv($left % 3600, 60), 2, '0', STR_PAD_LEFT) . ' นาที';
}

function decay_pct(string $created, string $expires): int
{
    $total = max(1, strtotime($expires) - strtotime($created));
    return max(3, min(100, (int)round((strtotime($expires) - time()) / $total * 100)));
}

function act_form(string $action, array $fields, string $inner, string $class = '', string $attrs = ''): string
{
    $h = '<form method="post" action="' . e(url('act')) . '"' . ($class ? ' class="' . $class . '"' : '') . ($attrs ? ' ' . $attrs : '') . '>' . csrf_field()
        . '<input type="hidden" name="a" value="' . e($action) . '">'
        . '<input type="hidden" name="back" value="' . e($_SERVER['REQUEST_URI'] ?? BASE) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . $inner . '</form>';
}

function post_icon(string $name): string
{
    $p = [
        'comment' => '<path d="M4 5h16v11H9l-5 4z"/>',
        'heart'   => '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/>',
        'trash'   => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'globe'   => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.5 3 14.5 0 18M12 3c-3 3.5-3 14.5 0 18"/>',
        'ring'    => '<circle cx="12" cy="12" r="8"/>',
        'image'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 8"/>',
        'pin'     => '<path d="M9 3h6l-1 6 4 4H6l4-4zM12 13v8"/>',
        'link'    => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'work'    => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5h6v2"/>',
        'place'   => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'qr'      => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
        'copy'    => '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>',
        'camera'  => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
    ][$name] ?? '';
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function render_post(array $p, array $me, bool $full = false): string
{
    $mine = (int)$p['author_id'] === (int)$me['id'];
    $canDel = $mine || $me['role'] === 'admin';
    $link = post_url((int)$p['id']);
    $hole = !empty($p['expires_at']);
    $h = '<article class="post' . ($hole ? ' black-hole' : '') . (is_orbit() && (int)($p['level'] ?? 0) === 2 ? ' black-box' : '') . '" id="p' . (int)$p['id'] . '"'
        . ($hole ? ' data-expires="' . (strtotime((string)$p['expires_at']) * 1000) . '" data-created="' . (strtotime((string)$p['created_at']) * 1000) . '"' : '') . '>';
    $h .= '<a class="post-av" href="' . e(profile_url($p['username'])) . '">' . avatar(['id' => $p['author_id'], 'display_name' => $p['display_name'], 'avatar_path' => $p['avatar_path']], 44) . '</a>';
    $h .= '<div class="post-main"><div class="post-top"><a class="post-name" href="' . e(profile_url($p['username'])) . '"><b>' . e($p['display_name']) . '</b> <span>@' . e($p['username']) . '</span></a>';
    $h .= '<span class="post-meta"><a href="' . e($link) . '" title="' . e(thai_date($p['created_at'])) . '">' . e(ago($p['created_at'])) . '</a> · '
        . '<span class="aud">' . (is_orbit() ? '' : post_icon($p['visibility'] === 'public' ? 'globe' : 'ring')) . e(audience_label($p, (int)$me['id'])) . '</span></span>';
    if ($hole) $h .= '<span class="decay-badge" data-decay title="Black Hole: โพสต์นี้จะหายเองเมื่อครบ 24 ชั่วโมง">⏳ <span data-decay-text>' . e(decay_text((string)$p['expires_at'])) . '</span></span>';
    if (!empty($p['_pinned'])) $h .= '<span class="pin-tag">' . post_icon('pin') . 'ปักหมุด</span>';
    if ($mine && !empty($p['_canpin'])) {
        $pinned = !empty($p['_pinned']);
        $h .= act_form($pinned ? 'unpin' : 'pin', ['id' => $p['id']], '<button class="icon-btn pin-btn' . ($pinned ? ' on' : '') . '" type="submit" title="' . ($pinned ? 'เลิกปักหมุด' : 'ปักหมุดไว้บนสุดของโปรไฟล์') . '" aria-label="' . ($pinned ? 'เลิกปักหมุด' : 'ปักหมุด') . '">' . post_icon('pin') . '</button>', 'post-pin');
    }
    if ($canDel) {
        $h .= act_form('post_delete', ['id' => $p['id']], '<button class="icon-btn" type="submit" title="ลบโพสต์" aria-label="ลบโพสต์">' . post_icon('trash') . '</button>', 'post-del', 'data-confirm="ลบโพสต์นี้?"');
    }
    $h .= '</div>';
    if ((string)$p['body'] !== '') $h .= '<div class="post-body' . ($full ? ' full' : '') . '">' . rich_text((string)$p['body']) . '</div>';
    if ($p['media']) {
        $h .= '<div class="media n' . min(count($p['media']), 4) . '">';
        foreach ($p['media'] as $m) {
            $src = BASE . $m['path'];
            $h .= '<a href="' . e($src) . '" target="_blank" rel="noopener"><img src="' . e($src) . '" alt="" loading="lazy"'
                . ($m['width'] ? ' width="' . (int)$m['width'] . '" height="' . (int)$m['height'] . '"' : '') . '></a>';
        }
        $h .= '</div>';
    }
    if ($hole) $h .= '<div class="decay-track" aria-hidden="true"><div class="decay-fill" style="width:' . decay_pct((string)$p['created_at'], (string)$p['expires_at']) . '%"></div></div>';
    $h .= '<div class="post-acts">';
    $h .= '<a class="pa" href="' . e($link) . '#comments" aria-label="ความเห็น ' . (int)$p['comment_count'] . '">' . post_icon('comment') . '<span>' . ((int)$p['comment_count'] ?: '') . '</span></a>';
    $h .= act_form('like', ['id' => $p['id']], '<button class="pa like' . ($p['liked'] ? ' on' : '') . '" type="submit" aria-pressed="' . ($p['liked'] ? 'true' : 'false') . '" aria-label="ถูกใจ">'
        . post_icon('heart') . '<span>' . ((int)$p['like_count'] ?: '') . '</span></button>', '', 'data-like');
    $h .= '</div></div></article>';
    return $h;
}

// กล่องโพสต์: ช่องข้อความ + "ระยะการมองเห็น" + รูป
//   /circles: 3 ขั้น (เฉพาะฉัน / วงที่เลือก / สาธารณะ)
//   /orbit:   5 ขั้น (Only Me / Black Box / Planet / Galaxy / Space) + สวิตช์ On Timeline (ปิด = Black Hole 24 ชม.)
function compose_form(array $me, string $idPrefix = 'c'): string
{
    $circles = my_circles((int)$me['id']);
    $orbit = is_orbit();
    if ($orbit) {
        $steps = [];
        foreach (ORBIT_LEVELS as $n => [$key, $emoji, $label, $desc]) $steps[] = [(string)$n, $n, $emoji . ' ' . $label, $desc];
        $start = $circles ? '3' : '5';
        $name = 'level';
        $circleSteps = '2,3';
    } else {
        $steps = [
            ['me', 1, 'เฉพาะฉัน', 'เก็บไว้ดูคนเดียว (และคนที่แท็ก)'],
            ['circles', 2, 'วงที่เลือก', 'เห็นเฉพาะคนในวงที่ติ๊ก'],
            ['public', 3, 'สาธารณะ', 'ทุกคนในระบบเห็นได้'],
        ];
        $start = $circles ? 'circles' : 'public';
        $name = 'visibility';
        $circleSteps = '2';
    }
    $max = count($steps);
    $startN = 1;
    foreach ($steps as [$val, $n]) if ($val === $start) $startN = $n;
    $id = fn(string $k) => $idPrefix . '-' . $k;
    $h = '<form class="compose" method="post" action="' . e(url('act')) . '" enctype="multipart/form-data">' . csrf_field()
        . '<input type="hidden" name="a" value="post_create"><input type="hidden" name="back" value="' . e($_SERVER['REQUEST_URI'] ?? BASE) . '">'
        . '<label class="sr" for="' . $id('body') . '">ข้อความโพสต์</label>'
        . '<textarea id="' . $id('body') . '" name="body" rows="3" maxlength="5000" class="composer-textarea" placeholder="ส่งความคิดของคุณเข้าวง… พิมพ์ @ชื่อผู้ใช้ เพื่อแท็กเพื่อน"></textarea>'
        . '<div class="thumbs" data-thumbs></div>'
        . '<fieldset class="o-range" data-range data-circle-steps="' . $circleSteps . '">'
        . '<div class="o-range-top"><legend>ระยะการมองเห็น</legend><span class="mono o-range-badge" data-range-label></span></div>'
        . '<input type="range" class="o-slider" min="1" max="' . $max . '" step="1" value="' . $startN . '" data-range-input aria-label="ระยะการมองเห็น" tabindex="-1">'
        . '<div class="o-steps" style="grid-template-columns:repeat(' . $max . ',1fr)">';
    foreach ($steps as [$val, $n, $label, $desc]) {
        $h .= '<label class="o-step"><input type="radio" name="' . $name . '" value="' . $val . '" data-step="' . $n . '" data-desc="' . e($desc) . '"' . ($val === $start ? ' checked' : '') . '><span>' . e($label) . '</span></label>';
    }
    $h .= '</div><div class="o-circles" data-range-circles>';
    if ($circles) {
        foreach ($circles as $i => $c) {
            $h .= '<label class="pill"><input type="checkbox" name="circles[]" value="' . (int)$c['id'] . '"' . ($i === 0 ? ' checked' : '') . '>'
                . '<i class="cdot" style="background:' . e($c['color']) . '"></i><span>' . e($c['name']) . '</span></label>';
        }
    } else {
        $h .= '<span class="muted small">ยังไม่มีวง <a href="' . e(url('circles')) . '">สร้างวงแรก</a></span>';
    }
    $h .= '</div>';
    if ($orbit) {
        $h .= '<label class="timeline-switch" data-timeline><span><b>🌠 On Timeline</b><small class="mono" data-timeline-help>เปิด: โพสต์อยู่ถาวร</small></span>'
            . '<input type="checkbox" name="ontimeline" value="1" checked role="switch" class="o-switch"></label>';
    }
    $h .= '</fieldset>'
        . '<div class="compose-bar"><label class="filter-chip file-btn">' . post_icon('image') . '<span>แนบรูป (สูงสุด ' . POST_MAX_IMAGES . ')</span>'
        . '<input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple data-thumbs-for></label>'
        . '<button class="btn primary launch" type="submit"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M4 12l16-8-6 16-2-6z"/></svg> โพสต์</button></div>'
        . '</form>';
    return $h;
}

// ย่อรูปให้ด้านยาวไม่เกิน $max แล้วบันทึกเป็น JPG (ไม่มี GD -> เก็บไฟล์เดิม)
function save_image(string $tmp, string $dir, string $name, int $max = 1600): ?array
{
    $info = @getimagesize($tmp);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $ext = $types[$info[2] ?? 0] ?? null;
    if (!$ext) return null;
    if (!is_dir($dir)) @mkdir($dir, 02775, true);
    [$w, $h] = [(int)$info[0], (int)$info[1]];
    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring((string)file_get_contents($tmp));
        if ($src) {
            $k = min(1, $max / max($w, $h, 1));
            $nw = max(1, (int)round($w * $k));
            $nh = max(1, (int)round($h * $k));
            $out = imagecreatetruecolor($nw, $nh);
            imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
            imagecopyresampled($out, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            if (imagejpeg($out, "$dir/$name.jpg", 85)) return ["$name.jpg", $nw, $nh, (int)filesize("$dir/$name.jpg")];
        }
    }
    if (move_uploaded_file($tmp, "$dir/$name.$ext")) return ["$name.$ext", $w, $h, (int)filesize("$dir/$name.$ext")];
    return null;
}
