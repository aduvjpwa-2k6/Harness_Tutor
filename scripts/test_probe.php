<?php
// Kiểm tra phần mô tả kết quả chạy theo mức gợi ý (không cần Docker/Gemini). Chạy: php scripts/test_probe.php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
$ok = 0; $bad = 0;
function c(string $name, bool $cond, $info = null): void {
    global $ok, $bad;
    $cond ? $ok++ : $bad++;
    echo ($cond ? 'PASS ' : 'FAIL ') . $name . ($cond ? '' : '  -> ' . json_encode($info, JSON_UNESCAPED_UNICODE)) . PHP_EOL;
}
$syntax = ['state' => 'compile_error', 'error_type' => 'SyntaxError', 'line' => 2, 'stderr' => "File \"<student>\", line 2\n    a = list(int((\nSyntaxError: invalid syntax"];
$l1 = CodeProbe::describe($syntax, 1);
c('L1 lỗi cú pháp: không lộ loại lỗi, số dòng, thông báo lỗi', !preg_match('/SyntaxError|dòng 2|invalid/u', $l1) && str_contains($l1, 'Chạy thử'), $l1);
$l2 = CodeProbe::describe($syntax, 2);
c('L2 lỗi cú pháp: có loại lỗi và số dòng, chưa có thông báo lỗi', str_contains($l2, 'SyntaxError') && str_contains($l2, 'dòng 2') && !str_contains($l2, 'invalid'), $l2);
$l3 = CodeProbe::describe($syntax, 3);
c('L3 lỗi cú pháp: có cả thông báo lỗi', str_contains($l3, 'invalid syntax'), $l3);
$wa = ['state' => 'wrong_answer', 'input' => "3\n1 2 3", 'expected' => '2', 'got' => '6'];
c('L1 sai kết quả: không lộ giá trị', !preg_match('/\b6\b/u', CodeProbe::describe($wa, 1)));
c('L2 sai kết quả: có input, mong đợi và kết quả thực tế', preg_match('/mong đợi "2"/u', CodeProbe::describe($wa, 2)) === 1);
c('Chưa có mã: không bình luận mã dán trong tin nhắn', str_contains(CodeProbe::describe(['state' => 'no_code'], 0), 'trống'));
c('Sandbox tắt: không kết luận đúng/sai', str_contains(CodeProbe::describe(['state' => 'sandbox_off'], 1), 'KHÔNG kết luận'));
$last = ['status' => 'runtime_error', 'passed' => 0, 'total' => 7, 'public_tests' => [['passed' => false, 'input' => '3', 'expected' => '2', 'actual' => '', 'stderr' => 'Traceback... NameError: tong']]];
c('filterLast L1: chỉ còn trạng thái và số test, không còn stderr', array_keys(CodeProbe::filterLast($last, 1)) === ['status', 'passed', 'total']);
c('filterLast L2: thêm test công khai sai nhưng vẫn không có stderr', !str_contains(json_encode(CodeProbe::filterLast($last, 2)), 'Traceback') && isset(CodeProbe::filterLast($last, 2)['public_tests_sai']));
c('filterLast L3: đầy đủ', CodeProbe::filterLast($last, 3) === $last);
c('Mã đánh số dòng', CodeProbe::numbered("a\nb") === "1: a\n2: b");
echo PHP_EOL . "Đạt $ok, lỗi $bad" . PHP_EOL;
exit($bad ? 1 : 0);
