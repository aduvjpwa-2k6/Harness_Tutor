<?php
// Sửa test "n = 0" của bài sum_even (thiếu dòng rỗng nên cả lời giải mẫu cũng lỗi EOFError) và bổ sung vài test biên.
// Chạy một lần: php scripts/fix_testcases.php   (chạy lại nhiều lần vẫn an toàn)
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
Database::init();
$db = Database::conn();

$u = $db->prepare("UPDATE testcases SET input=? WHERE problem_id='sum_even' AND input=? AND expected='0'");
$u->execute(["0\n\n", "0\n"]);
echo "Đã sửa test n=0: " . $u->rowCount() . " dòng\n";

$extra = [
    ["5\n-2 -3 4 0 7", '2', 0],   // số âm và số 0 (công khai)
    ["1\n7", '0', 1],              // một phần tử lẻ
    ["1\n-4", '-4', 1],            // một phần tử chẵn âm
];
$chk = $db->prepare("SELECT COUNT(*) FROM testcases WHERE problem_id='sum_even' AND input=?");
$ins = $db->prepare("INSERT INTO testcases(problem_id,input,expected,is_hidden) VALUES('sum_even',?,?,?)");
foreach ($extra as [$in, $exp, $hid]) {
    $chk->execute([$in]);
    if ((int) $chk->fetchColumn() === 0) { $ins->execute([$in, $exp, $hid]); echo "Thêm test: " . json_encode($in) . "\n"; }
}
echo "Tổng test sum_even: " . $db->query("SELECT COUNT(*) FROM testcases WHERE problem_id='sum_even'")->fetchColumn() . "\n";
