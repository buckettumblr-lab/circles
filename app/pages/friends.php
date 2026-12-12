<?php
defined('BASE') || exit;

// เพื่อน: คำขอที่รอตอบ คำขอที่ส่งไป และรายชื่อเพื่อน
$me = need_login();
$uid = (int)$me['id'];
$cols = 'u.id, u.username, u.display_name, u.avatar_path, u.is_private';
$incoming = q("SELECT $cols, f.created_at FROM friendships f JOIN users u ON u.id = f.requester_id WHERE f.addressee_id = ? AND f.status = 'pending' AND u.status = 'active' ORDER BY f.created_at DESC", [$uid])->fetchAll();
$outgoing = q("SELECT $cols, f.created_at FROM friendships f JOIN users u ON u.id = f.addressee_id WHERE f.requester_id = ? AND f.status = 'pending' AND u.status = 'active' ORDER BY f.created_at DESC", [$uid])->fetchAll();
$friends = q("SELECT $cols FROM friendships f JOIN users u ON u.id = IF(f.requester_id = ?, f.addressee_id, f.requester_id)
              WHERE (f.requester_id = ? OR f.addressee_id = ?) AND f.status = 'accepted' AND u.status = 'active' ORDER BY u.display_name", [$uid, $uid, $uid])->fetchAll();

function person(array $p, string $actions, string $note = ''): string
{
    return '<li><a class="who" href="' . e(profile_url($p['username'])) . '">' . avatar($p, 44) . '<span><b>' . e($p['display_name']) . ($p['is_private'] ? ' ' . lock_icon() : '') . '</b><small>@' . e($p['username']) . ($note !== '' ? ' · ' . e($note) : '') . '</small></span></a>'
        . '<div class="row-gap tight">' . $actions . '</div></li>';
}

page_start('เพื่อน', 'friends');
?>
<header class="head"><div><h1>เพื่อน</h1><small><?= count($friends) ?> คน<?= $me['is_private'] ? ' · บัญชีของคุณเป็นส่วนตัว' : '' ?></small></div></header>

<section class="card">
  <h2>คำขอเป็นเพื่อน <?= $incoming ? '<span class="tag st-ans">' . count($incoming) . '</span>' : '' ?></h2>
  <?php if (!$incoming): ?><p class="muted">ไม่มีคำขอที่รอตอบ</p><?php endif; ?>
  <ul class="people">
    <?php foreach ($incoming as $p): ?>
      <?= person($p,
          act_form('friend_accept', ['user' => $p['id']], '<button class="btn small primary" type="submit">ตอบรับ</button>', 'inline-form')
          . act_form('friend_decline', ['user' => $p['id']], '<button class="btn small" type="submit">ปฏิเสธ</button>', 'inline-form'),
          'ขอเมื่อ ' . ago($p['created_at'])) ?>
    <?php endforeach; ?>
  </ul>
</section>

<section class="card">
  <h2>เพื่อนของฉัน</h2>
  <?php if (!$friends): ?><p class="muted">ยังไม่มีเพื่อน · <a href="<?= e(url('people')) ?>">ค้นหาคน</a></p><?php endif; ?>
  <ul class="people">
    <?php foreach ($friends as $p): ?>
      <?= person($p,
          '<a class="btn small" href="' . e(url('messages', ['with' => $p['username']])) . '">ข้อความ</a>'
          . act_form('unfriend', ['user' => $p['id']], '<button class="btn small" type="submit">เลิกเป็นเพื่อน</button>', 'inline-form', 'data-confirm="เลิกเป็นเพื่อนกับ ' . e($p['display_name']) . '?"')) ?>
    <?php endforeach; ?>
  </ul>
</section>

<?php if ($outgoing): ?>
<section class="card">
  <h2>คำขอที่ส่งไป</h2>
  <ul class="people">
    <?php foreach ($outgoing as $p): ?>
      <?= person($p, act_form('friend_cancel', ['user' => $p['id']], '<button class="btn small" type="submit">ยกเลิกคำขอ</button>', 'inline-form'), 'รอเขาตอบรับ') ?>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<?php page_end();
