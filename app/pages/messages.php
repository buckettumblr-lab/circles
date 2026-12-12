<?php
defined('BASE') || exit;

$me = need_login();
$with = null;
if (isset($_GET['with'])) {
    $with = q('SELECT id, username, display_name, avatar_path, status, role FROM users WHERE username = ?', [strtolower((string)$_GET['with'])])->fetch() ?: null;
    if (!$with || (int)$with['id'] === (int)$me['id']) redirect(url('messages'));
    // บัญชีส่วนตัว: ทักได้เมื่อเป็นเพื่อน อยู่ในวงของเขา หรือเคยคุยกันแล้ว
    $full = q('SELECT * FROM users WHERE id = ?', [$with['id']])->fetch();
    $talked = (bool)q('SELECT 1 FROM messages WHERE (sender_id = ? AND recipient_id = ?) OR (sender_id = ? AND recipient_id = ?) LIMIT 1', [$me['id'], $with['id'], $with['id'], $me['id']])->fetch();
    if (!$talked && !can_view_profile($full, $me)) {
        flash($with['display_name'] . ' เป็นบัญชีส่วนตัว ขอเป็นเพื่อนก่อนจึงจะส่งข้อความได้', 'warn');
        redirect(profile_url($with['username']));
    }
}

if (is_post() && $with) {
    check_csrf();
    $body = post('body');
    if ($body === '' || mb_strlen($body) > 2000) {
        flash('ข้อความต้องมี 1–2,000 ตัวอักษร', 'warn');
    } elseif ($with['status'] !== 'active') {
        flash('ส่งไม่ได้ บัญชีนี้ถูกระงับอยู่', 'warn');
    } else {
        q('INSERT INTO messages (sender_id, recipient_id, body) VALUES (?,?,?)', [$me['id'], $with['id'], $body]);
    }
    redirect(url('messages', ['with' => $with['username']]) . '#end');
}

function render_thread(array $msgs, array $me, array $with): void
{
    if (!$msgs) {
        echo '<p class="muted center pad">ยังไม่มีข้อความ ทักทาย ' . e($with['display_name']) . ' ได้เลย</p>';
        return;
    }
    $lastDay = '';
    foreach ($msgs as $m) {
        $day = thai_date($m['created_at'], false);
        if ($day !== $lastDay) {
            echo '<div class="day-sep">' . e($day) . '</div>';
            $lastDay = $day;
        }
        $mine = (int)$m['sender_id'] === (int)$me['id'];
        echo '<div class="msg' . ($mine ? ' mine' : '') . '"><div class="bubble">' . nl2br(e($m['body'])) . '</div><small>'
            . e(date('H:i', strtotime($m['created_at'])))
            . ($mine ? ($m['read_at'] ? ' · อ่านแล้ว' : ' · ส่งแล้ว') : '') . '</small></div>';
    }
    echo '<span id="end"></span>';
}

$msgs = [];
if ($with) {
    q('UPDATE messages SET read_at = NOW() WHERE sender_id = ? AND recipient_id = ? AND read_at IS NULL', [$with['id'], $me['id']]);
    $msgs = q(
        'SELECT * FROM (SELECT * FROM messages WHERE (sender_id = ? AND recipient_id = ?) OR (sender_id = ? AND recipient_id = ?) ORDER BY id DESC LIMIT 200) t ORDER BY id',
        [$me['id'], $with['id'], $with['id'], $me['id']]
    )->fetchAll();
    if (isset($_GET['partial'])) {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        render_thread($msgs, $me, $with);
        exit;
    }
}

$convos = q(
    'SELECT u.id, u.username, u.display_name, u.avatar_path, m.body, m.created_at, m.sender_id,
        (SELECT COUNT(*) FROM messages x WHERE x.sender_id = u.id AND x.recipient_id = ? AND x.read_at IS NULL) AS unread
     FROM (SELECT IF(sender_id = ?, recipient_id, sender_id) AS oid, MAX(id) AS mid
           FROM messages WHERE sender_id = ? OR recipient_id = ? GROUP BY oid) c
     JOIN messages m ON m.id = c.mid
     JOIN users u ON u.id = c.oid
     ORDER BY c.mid DESC LIMIT 100',
    [$me['id'], $me['id'], $me['id'], $me['id']]
)->fetchAll();

$quick = ['สวัสดี', 'ได้เลย', 'ขอบคุณนะ', 'เดี๋ยวตอบนะ', 'โอเค เจอกัน'];

page_start($with ? 'คุยกับ ' . $with['display_name'] : 'ข้อความ', 'messages', true);
?>
<div class="dm<?= $with ? ' open' : '' ?>">
  <aside class="dm-list card flat" aria-label="บทสนทนา">
    <h1>ข้อความ</h1>
    <?php if (!$convos): ?>
      <p class="muted">ยังไม่มีบทสนทนา เลือกคนจาก<a href="<?= e(url('home')) ?>">หน้าแรก</a>แล้วกด "ส่งข้อความ"</p>
    <?php endif; ?>
    <ul>
      <?php foreach ($convos as $c): ?>
      <li><a class="conv<?= $with && (int)$with['id'] === (int)$c['id'] ? ' on' : '' ?>" href="<?= e(url('messages', ['with' => $c['username']])) ?>#end">
        <?= avatar($c, 44) ?>
        <span class="cv-main"><b><?= e($c['display_name']) ?></b><small><?= (int)$c['sender_id'] === (int)$me['id'] ? 'คุณ: ' : '' ?><?= e(mb_strimwidth($c['body'], 0, 60, '…')) ?></small></span>
        <span class="cv-side"><small><?= e(ago($c['created_at'])) ?></small><?php if ($c['unread']): ?><b class="badge"><?= (int)$c['unread'] ?></b><?php endif; ?></span>
      </a></li>
      <?php endforeach; ?>
    </ul>
  </aside>

  <section class="dm-thread card flat">
    <?php if (!$with): ?>
      <div class="empty-thread"><?= icon('chat') ?><p>เลือกบทสนทนาทางซ้าย หรือเริ่มคุยกับคนใหม่จาก<a href="<?= e(url('home')) ?>">หน้าแรก</a></p></div>
    <?php else: ?>
      <header class="th-head">
        <a class="btn ghost back" href="<?= e(url('messages')) ?>" aria-label="กลับไปรายการ">←</a>
        <a class="who" href="<?= e(url('profile', ['u' => $with['username']])) ?>"><?= avatar($with, 40) ?><span><b><?= e($with['display_name']) ?></b><small>@<?= e($with['username']) ?></small></span></a>
      </header>
      <div class="thread" id="thread" data-poll="<?= e(url('messages', ['with' => $with['username'], 'partial' => 1])) ?>">
        <?php render_thread($msgs, $me, $with); ?>
      </div>
      <?php if ($with['status'] === 'active'): ?>
      <form method="post" class="composer">
        <?= csrf_field() ?>
        <div class="quick"><?php foreach ($quick as $qk): ?><button type="button" class="chip" data-fill="#body" data-text="<?= e($qk) ?>"><?= e($qk) ?></button><?php endforeach; ?></div>
        <div class="send-row">
          <label for="body" class="sr">ข้อความ</label>
          <textarea id="body" name="body" rows="2" maxlength="2000" placeholder="เขียนข้อความ" data-enter-submit required></textarea>
          <button class="btn primary" type="submit">ส่ง</button>
        </div>
      </form>
      <?php else: ?>
      <p class="muted pad">บัญชีนี้ถูกระงับ ส่งข้อความไม่ได้</p>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
<?php page_end();
