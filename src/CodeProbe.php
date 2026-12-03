<?php
declare(strict_types=1);

/**
 * "Công cụ" chạy thử mã hiện có trong ô soạn mã bằng sandbox, chỉ với TEST CÔNG KHAI của bài (không bao giờ dùng test ẩn,
 * không ghi vào bảng submissions nên không làm tăng mức gợi ý). Kết quả là nguồn sự thật đưa vào prompt;
 * mức gợi ý quyết định gia sư được biết chi tiết đến đâu (spec 4.7: harness tính kết quả, mô hình chỉ diễn giải theo mức).
 */
final class CodeProbe {
    public function __construct(private SandboxRunner $runner) {}

    /** Chạy mã trên tối đa $maxTests test công khai, dừng ở lần lỗi/sai đầu tiên. */
    public function run(string $sessionId, string $code, ?string $problemId, int $maxTests = 3): array {
        if (trim($code) === '') return ['state' => 'no_code'];
        if (!$this->runner->isEnabled()) return ['state' => 'sandbox_off'];

        $db = Database::conn();
        $tests = [];
        if ($problemId) {
            $q = $db->prepare('SELECT input, expected FROM testcases WHERE problem_id=? AND is_hidden=0 ORDER BY id LIMIT ' . (int) $maxTests);
            $q->execute([$problemId]);
            $tests = $q->fetchAll();
        }
        if (!$tests) $tests = [['input' => '', 'expected' => null]];   // bài không có test công khai: chỉ xem mã có chạy được không

        $t0 = microtime(true);
        $out = ['state' => 'passed', 'ran' => 0];
        foreach ($tests as $t) {
            $r = $this->runner->runPython($code, (string) $t['input']);
            $out['ran']++;
            $status = (string) ($r['status'] ?? 'error');
            $stderr = (string) ($r['stderr'] ?? '');
            if ($status === 'ok') {
                if ($t['expected'] === null) continue;
                $got = trim((string) ($r['stdout'] ?? ''));
                if ($got !== trim((string) $t['expected'])) {
                    $out += ['input' => rtrim((string) $t['input'], "\r\n"), 'expected' => trim((string) $t['expected']), 'got' => mb_substr($got, 0, 300)];
                    $out['state'] = 'wrong_answer';
                    break;
                }
                continue;
            }
            if ($status === 'timeout') { $out['state'] = 'timeout'; break; }
            if ($status === 'runtime_error') {
                $out['state'] = preg_match('/\b(?:SyntaxError|IndentationError|TabError)\b/', $stderr) ? 'compile_error' : 'runtime_error';
                $out['error_type'] = preg_match_all('/^([A-Za-z]*(?:Error|Exception))\b/m', $stderr, $m) ? end($m[1]) : '';
                $out['line'] = preg_match_all('/File "<student>", line (\d+)/', $stderr, $m2) ? (int) end($m2[1]) : null;
                $out['stderr'] = mb_substr(self::cleanStderr($stderr), -600);
                break;
            }
            $out['state'] = 'system_error';                                   // docker/sandbox lỗi, output quá dài, mã bị từ chối...
            break;
        }
        log_tool($sessionId, 'run_code', ['source' => 'chat_probe', 'bytes' => strlen($code)], $out, (int) ((microtime(true) - $t0) * 1000));
        return $out;
    }

    /** Mô tả kết quả cho prompt. Mức càng thấp càng ít chi tiết; L0–L1 chỉ cho biết LOẠI kết quả. */
    public static function describe(array $p, int $level): string {
        $state = $p['state'] ?? 'system_error';
        $hint = 'Hãy mời người học tự bấm "Chạy thử" và đọc kỹ thông báo; không tự kết luận thay họ.';
        switch ($state) {
            case 'no_code':
                return 'Ô soạn mã đang trống. Nếu người học hỏi về mã, mời họ viết thử một đoạn rồi bấm "Chạy thử". Không bình luận về mã dán trong tin nhắn.';
            case 'sandbox_off':
                return 'Hệ thống chưa chạy được mã (sandbox đang tắt). KHÔNG kết luận mã đúng hay sai. ' . $hint;
            case 'system_error':
                return 'Hệ thống không chạy được mã lần này (lỗi hệ thống). KHÔNG kết luận mã đúng hay sai. ' . $hint;
            case 'passed':
                return 'Mã đạt các ví dụ công khai đã thử (chưa biết kết quả các test ẩn). Khen ngắn gọn, hỏi người học còn trường hợp biên nào cần kiểm tra; không tiết lộ test ẩn.';
            case 'timeout':
                $s = 'Mã chạy quá thời gian cho phép. Hãy hỏi người học: chương trình của em có lúc nào dừng lại không?';
                return $level >= 2 ? $s . ' (Được gợi ý hướng tới điều kiện dừng của vòng lặp bằng câu hỏi.)' : $s . ' Không nêu nguyên nhân cụ thể.';
            case 'wrong_answer':
                if ($level <= 1) return 'Mã chạy được nhưng kết quả KHÁC kết quả mong đợi ở ít nhất một ví dụ công khai. Không nêu giá trị, không chỉ chỗ sai. Hãy hỏi người học tự chạy ví dụ trong đề và so sánh kết quả của mình với kết quả mong đợi.';
                return 'Mã chạy được nhưng sai ở ví dụ công khai: input ' . json_encode($p['input'] ?? '', JSON_UNESCAPED_UNICODE) . ', mong đợi ' . json_encode($p['expected'] ?? '', JSON_UNESCAPED_UNICODE) . ', mã cho ra ' . json_encode($p['got'] ?? '', JSON_UNESCAPED_UNICODE) . '. Chỉ được hỏi gợi mở để người học tự tìm nguyên nhân' . ($level >= 3 ? '.' : '; không nói thẳng cách sửa.');
            case 'compile_error':
            case 'runtime_error':
                $kind = $state === 'compile_error' ? 'lỗi cú pháp (mã không chạy được)' : 'lỗi khi chạy';
                if ($level <= 1) return "Mã bị $kind. KHÔNG nêu loại lỗi, vị trí hay cách sửa. Hãy mời người học bấm \"Chạy thử\", đọc kỹ thông báo lỗi và nói lại bằng lời của họ thông báo đó cho biết điều gì.";
                $s = "Mã bị $kind";
                if (!empty($p['error_type'])) $s .= ' (' . $p['error_type'] . ')';
                if (!empty($p['line'])) $s .= ', gần dòng ' . $p['line'];
                $s .= '. Chỉ được hỏi gợi mở để người học tự nhận ra' . ($level >= 3 ? '.' : '; không nói thẳng cách sửa.');
                if ($level >= 3 && !empty($p['stderr'])) $s .= "\nThông báo lỗi:\n" . $p['stderr'];
                return $s;
        }
        return 'Không có kết quả chạy.';
    }

    /** Mã có đánh số dòng, để gia sư chỉ vị trí bằng câu hỏi (chỉ đưa vào prompt từ L2 trở lên hoặc ở chế độ Trợ lý). */
    public static function numbered(string $code): string {
        $out = [];
        foreach (preg_split('/\R/u', mb_substr($code, 0, 6000)) ?: [] as $i => $line) $out[] = ($i + 1) . ': ' . $line;
        return implode("\n", $out);
    }

    /** Kết quả chấm gần nhất đưa vào prompt: L0–L1 chỉ còn trạng thái và số test đạt; L2 thêm test công khai sai; từ L3 đầy đủ. */
    public static function filterLast(array $last, int $level): array {
        if (!$last || $level >= 3) return $last;
        $out = ['status' => $last['status'] ?? null, 'passed' => $last['passed'] ?? null, 'total' => $last['total'] ?? null];
        if ($level === 2) {
            foreach ($last['public_tests'] ?? [] as $t) {
                if (empty($t['passed'])) { $out['public_tests_sai'][] = ['input' => $t['input'] ?? '', 'expected' => $t['expected'] ?? '', 'actual' => $t['actual'] ?? '']; break; }
            }
        }
        return $out;
    }

    /** Bỏ các dòng traceback thuộc lớp bọc của sandbox (base64/exec/compile), chỉ giữ phần của người học. */
    private static function cleanStderr(string $e): string
    {
        $keep = [];
        foreach (preg_split('/\R/', $e) as $ln) {
            if (preg_match('/base64|exec\(compile|<string>|^\s*[~^]+\s*$/', $ln)) continue;
            if (preg_match('/^Traceback \(most recent call last\):/', $ln)) continue;
            $keep[] = $ln;
        }
        return trim(implode("\n", $keep));
    }
}
