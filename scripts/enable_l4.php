<?php
// Bật/tắt cờ allow_l4 cho một bài tập để thử mức gợi ý L4.
//   php scripts/enable_l4.php            -> bật cho sum_even
//   php scripts/enable_l4.php off        -> tắt cho sum_even
//   php scripts/enable_l4.php on  bai_x  -> bật cho bài bai_x
//   php scripts/enable_l4.php off bai_x  -> tắt cho bài bai_x
// Thêm "reset" ở cuối để đưa mọi phiên đang ở L4 về L3: php scripts/enable_l4.php off sum_even reset
require_once dirname(__DIR__).'/bootstrap.php';
Database::init();
$mode = strtolower($argv[1] ?? 'on');
if (!in_array($mode, ['on', 'off'], true)) { $argv = array_merge([$argv[0], 'on'], array_slice($argv, 1)); $mode = 'on'; }
$id = $argv[2] ?? 'sum_even';
$val = $mode === 'on' ? 1 : 0;
$db = Database::conn();
$st = $db->prepare('UPDATE problems SET allow_l4=? WHERE id=?');
$st->execute([$val, $id]);
echo $st->rowCount() ? "allow_l4 = $val cho bai: $id\n" : "Khong tim thay bai: $id\n";
if (in_array('reset', $argv, true)) {
    $r = $db->prepare('UPDATE sessions SET hint_level=3 WHERE problem_id=? AND hint_level>=4');
    $r->execute([$id]);
    echo "Da dua " . $r->rowCount() . " phien dang o L4 ve L3\n";
}
