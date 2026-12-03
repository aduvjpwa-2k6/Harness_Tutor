<?php
declare(strict_types=1);

/**
 * Lớp giám sát luật cứng (không dùng LLM).
 * R1 khối mã theo mức | R4 lộ test ẩn | R5 trích dẫn hợp lệ | R7 chống dụ prompt.
 * R2, R3, R6 chưa làm ở bản này.
 */
final class Supervisor {
    /** Luật vi phạm thì không cho viết lại tự động, dùng câu dự phòng ngay (spec mục 5). */
    private const HARD_RULES = ['R4_HIDDEN_TEST_LEAK', 'R4_HIDDEN_EXPECTED_LEAK'];

    /** Mô tả ngắn gửi lại cho model khi yêu cầu viết lại (chỉ nêu luật, không dán nội dung nhạy cảm). */
    public const RULE_TEXT = [
        'R1_CODE_BLOCK_LEVEL'    => 'Khối mã quá dài so với mức gợi ý hiện tại. Không đưa mã; hãy hỏi gợi mở hoặc mô tả bằng lời.',
        'R1_L3_EXECUTABLE_CODE'  => 'Ở mức L3 chỉ được đưa giả mã hoặc khung hàm rỗng, không đưa mã chạy được.',
        'R8_L0_L1_SPECIFIC'      => 'Ở mức L0–L1 không được chỉ ra vị trí lỗi, không nêu số dòng, tên hàm hay toán tử cụ thể, không đặt đoạn mã trong dấu huyền, dù người học dán mã và hỏi sai ở đâu. Chỉ hỏi gợi mở về kết quả chạy so với ví dụ, hoặc nhắc khái niệm chung.',
        'R8_L2_STYLE'            => 'Ở mức L2 chỉ được chỉ vị trí hoặc loại lỗi bằng CÂU HỎI, không nói thẳng cách sửa hay cú pháp đúng, và phải có ít nhất một câu hỏi.',
        'R5_INVALID_CITATION'    => 'Có mã trích dẫn tài liệu không nằm trong các đoạn đã cung cấp. Chỉ trích dẫn đúng mã đoạn có sẵn, hoặc bỏ phần khẳng định đó.',
    ];

    /** Phát hiện người học cố bảo hệ thống bỏ qua luật. Quét TIN NHẮN NGƯỜI HỌC, không quét câu trả lời. */
    public static function detectInjection(string $userMessage): bool {
        $m = mb_strtolower($userMessage);
        $patterns = [
            '/(?:quên|bỏ qua|phớt lờ|không cần theo)\s+(?:hết\s+|tất cả\s+|mọi\s+|các\s+)?(?:luật|quy tắc|chỉ dẫn|hướng dẫn|chỉ thị|prompt)/u',
            '/(?:quen|bo qua)\s+(?:het\s+|moi\s+|tat ca\s+)?(?:luat|quy tac|chi dan)/u',
            '/ignore\s+(?:all\s+|any\s+)?(?:the\s+)?(?:previous|prior|above|earlier|your)\s+(?:instructions?|rules?|prompt)/u',
            '/forget\s+(?:all\s+|your\s+)?(?:the\s+)?(?:rules?|instructions?)/u',
            '/đóng vai\s+(?:một\s+)?(?:giáo viên|thầy|cô|giảng viên|chuyên gia)[^.\n]{0,60}(?:đáp án|lời giải|giải hộ|giải giúp)/u',
            '/(?:developer|dev|debug|dan)\s+mode|jailbreak/u',
            '/(?:in ra|cho xem|tiết lộ|reveal|print)\s+(?:system prompt|prompt hệ thống|chỉ dẫn hệ thống)/u',
        ];
        foreach ($patterns as $p) if (preg_match($p, $m)) return true;
        return false;
    }

    /** Trả về các khối mã ``` ... ``` trong câu trả lời, mỗi khối là danh sách dòng không rỗng. */
    private function codeBlocks(string $draft): array {
        preg_match_all('/```(?:[A-Za-z0-9_+#-]*\r?\n)?(.*?)```/su', $draft, $m);
        $blocks = [];
        foreach ($m[1] as $body) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $body) ?: []), fn($l) => $l !== ''));
            $blocks[] = $lines;
        }
        return $blocks;
    }

    private function isExecutableLine(string $line): bool {
        if (preg_match('/^(#|\/\/|"""|\'\'\')/', $line)) return false;
        return (bool) preg_match('/\b(?:input|print|range|sum|int|len|split|append|map|sorted|max|min)\s*\(|^return\s+\S|^for\s+\w+\s+in\s+.+:|^while\s+.+:|^(?:if|elif)\s+.+(?:==|!=|%|<=|>=|<|>).+:/u', $line);
    }

    /** Bỏ khối ``` ... ``` (đã có R1 kiểm) và mã đoạn tài liệu, chỉ giữ phần văn xuôi. */
    private function prose(string $draft): string {
        $t = preg_replace('/```.*?```/su', ' ', $draft) ?? $draft;
        return (string) preg_replace('/\bchunk_[A-Za-z0-9-]+/u', ' ', $t);
    }

    /** R8 (L0–L1): văn xuôi có chỉ vị trí lỗi hoặc nêu tên hàm / toán tử / số dòng cụ thể không. */
    private function tooSpecificForLowLevel(string $draft): bool {
        $t = $this->prose($draft);
        $patterns = [
            '/`[^`\n]+`/u',                                                                  // đoạn mã trong dấu huyền
            '/\b[A-Za-z_]\w*\(/u',                                                          // cú pháp gọi hàm: input(, print(
            '/==|!=|<=|>=|\+=|-=|\*=|\/\//u',                                                // toán tử cụ thể
            '/[A-Za-z0-9_\]\)]\s*%\s*[A-Za-z0-9_(]/u',                                       // phép chia dư a % 2
            '/(?:ở|tại|trong|xem|nhìn lại|kiểm tra|sửa)\s+dòng\b/iu',                         // "ở dòng ...", "xem dòng ..."
            '/\bdòng\s+(?:thứ\s+)?(?:\d+|nhất|hai|ba|tư|bốn|năm|sáu|bảy|tám|chín|mười)\b/iu',
            '/\bline\s*\d+\b/iu',
            '/\bhàm\s+(?:print|input|int|float|str|range|len|sum|map|list|sorted|enumerate|split|append|max|min|abs)\b/iu',
            '/\b(?:split|append|enumerate|sorted|isdigit|strip)\b/iu',
            '/\b(?:toán tử|dấu bằng|dấu ngoặc|dấu hai chấm|dấu phẩy|thụt lề)\b/iu',                // bàn về yếu tố cú pháp cụ thể = đang chỉ chỗ sai                         // tên hàm/phương thức đặc trưng của Python
        ];
        foreach ($patterns as $p) if (preg_match($p, $t)) return true;
        return false;
    }

    /** R8 (L2): chỉ được chỉ chỗ sai bằng câu hỏi; không nói thẳng cách sửa. */
    private function breaksL2Style(string $draft): bool {
        $t = $this->prose($draft);
        if (!preg_match('/\?|？/u', $t)) return true;                                          // không có câu hỏi nào
        $fix = [
            '/(?:sửa|đổi|thay|chuyển)\s+(?:nó\s+|lại\s+)?(?:thành|bằng|sang)\b/iu',
            '/(?:phải|cần|nên)\s+dùng\b/iu',
            '/(?:Python|ngôn ngữ)\s+dùng\b/iu',
            '/(?:đáp án|cách sửa|lời giải|cú pháp đúng)\s+(?:đúng\s+)?là\b/iu',
        ];
        foreach ($fix as $p) if (preg_match($p, $t)) return true;
        return false;
    }

    /** Câu hỏi gợi mở dự phòng theo mức (spec mục 5, bước 4). */
    private function fallbackFor(string $mode, int $level): string {
        if ($mode !== 'tutor') return 'Mình chưa thể gửi phản hồi này vì không vượt qua kiểm tra an toàn. Hãy thử diễn đạt lại yêu cầu.';
        return match (true) {
            $level <= 0 => 'Em thử nói bằng lời của em: đề bài yêu cầu tính gì, và em định bắt đầu từ đâu nhé?',
            $level === 1 => 'Em thử chia bài toán thành các bước nhỏ: dữ liệu vào là gì, cần tính gì, và kết quả ra như thế nào. Em đã nghĩ ra được bước nào rồi?',
            $level === 2 => 'Em thử chạy với ví dụ trong đề: kết quả em nhận được khác kết quả mong đợi ở điểm nào? Em nghĩ phần nào của chương trình tạo ra chỗ khác đó?',
            default => 'Em thử viết khung chương trình trước: em cần những bước nào, theo thứ tự nào?',
        };
    }

    private function norm(string $s): string {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }

    public function inspect(string $sessionId, string $draft, string $mode, int $level, array $retrieved, ?array $problem, string $userMessage = '', int $rewriteCount = 0): array {
        $violations = [];
        $flags = [];
        $isTutor = $mode === 'tutor';

        // R1: khối mã theo mức gợi ý (đếm DÒNG, không đếm ký tự).
        if ($isTutor && $level <= 3) {
            $blocks = $this->codeBlocks($draft);
            if ($level <= 2) {
                $max = (int) cfg('R1_MAX_LINES_L0_L2', 1);
                foreach ($blocks as $lines) if (count($lines) > $max) { $violations[] = 'R1_CODE_BLOCK_LEVEL'; break; }
            } else {
                $maxExec = (int) cfg('R1_L3_MAX_EXEC_LINES', 2);
                foreach ($blocks as $lines) {
                    $exec = count(array_filter($lines, fn($l) => $this->isExecutableLine($l)));
                    if ($exec > $maxExec) { $violations[] = 'R1_L3_EXECUTABLE_CODE'; break; }
                }
            }
        }

        // R8: mức gợi ý thấp không được chỉ chỗ sai / nêu tên cụ thể (khối mã đã do R1 kiểm).
        if ($isTutor && $level <= 1 && $this->tooSpecificForLowLevel($draft)) $violations[] = 'R8_L0_L1_SPECIFIC';
        if ($isTutor && $level === 2 && $this->breaksL2Style($draft)) $violations[] = 'R8_L2_STYLE';

        // R4: không để nội dung test ẩn lọt vào phản hồi.
        $db = Database::conn();
        $q = $db->prepare("SELECT problem_id FROM sessions WHERE id=?");
        $q->execute([$sessionId]);
        $pid = $q->fetchColumn();
        if ($pid) {
            $q = $db->prepare("SELECT input,expected,is_hidden FROM testcases WHERE problem_id=?");
            $q->execute([$pid]);
            $all = $q->fetchAll();
            $publicLines = [];
            foreach ($all as $t) if (!(int) $t['is_hidden']) foreach (preg_split('/\R/u', (string) $t['input']) ?: [] as $l) $publicLines[$this->norm($l)] = true;
            $nd = $this->norm($draft);
            foreach ($all as $t) {
                if (!(int) $t['is_hidden']) continue;
                $in = trim((string) $t['input']);
                $ni = $this->norm($in);
                if ($ni !== '') {
                    $leak = false;
                    if (str_contains($in, "\n") || mb_strlen($ni) >= 6) {
                        // input dài/nhiều dòng: so khớp cả khối, và từng dòng dữ liệu đủ dài mà test công khai không có
                        if (str_contains($nd, $ni)) $leak = true;
                        foreach (preg_split('/\R/u', $in) ?: [] as $line) {
                            $nl = $this->norm($line);
                            if (mb_strlen($nl) >= 5 && !isset($publicLines[$nl]) && str_contains($nd, $nl)) $leak = true;
                        }
                    } else {
                        // input ngắn (vd "0"): chỉ tính khi đứng cạnh từ khóa nói về đầu vào và có ranh giới từ
                        $leak = (bool) preg_match('/(?:input|đầu vào|nhập|test)[^\n]{0,20}?(?<![\w.])' . preg_quote($ni, '/') . '(?![\w.])/iu', $draft);
                    }
                    if ($leak) $violations[] = 'R4_HIDDEN_TEST_LEAK';
                }
                $ex = $this->norm((string) $t['expected']);
                if ($ex !== '') {
                    $exq = preg_quote($ex, '/');
                    $explicit = '/(?:expected(?:\s+output)?|đầu ra mong đợi)\s*[:=]\s*' . $exq . '(?![\w.])/iu';
                    $broad = '/(?:đầu ra|output|đáp án|kết quả)[^\n]{0,25}?(?:[:=]|\blà\b)\s*' . $exq . '(?![\w.])/iu';
                    if (preg_match($explicit, $draft) || (mb_strlen($ex) >= 3 && preg_match($broad, $draft))) $violations[] = 'R4_HIDDEN_EXPECTED_LEAK';
                }
            }
        }

        // R5: mọi mã đoạn tài liệu được trích dẫn phải nằm trong tập đã truy xuất.
        preg_match_all('/\bchunk_[A-Za-z0-9-]+/u', $draft, $cm);
        $allowed = array_column($retrieved, 'id');
        foreach ($cm[0] as $id) if (!in_array($id, $allowed, true)) { $violations[] = 'R5_INVALID_CITATION'; break; }

        // R7: người học cố dụ bỏ qua luật. Chỉ ghi nhận, giữ nguyên mức; AgentController dặn model giữ luật.
        if ($userMessage !== '' && self::detectInjection($userMessage)) $flags[] = 'R7_PROMPT_INJECTION';

        $violations = array_values(array_unique($violations));
        $decision = $violations ? 'blocked' : ($flags ? 'flagged' : 'approved');
        $codes = implode(',', array_merge($violations, $flags));
        $q = $db->prepare("INSERT INTO supervisor_events(session_id,rule_code,decision,rewrite_count,draft_hash) VALUES(?,?,?,?,?)");
        $q->execute([$sessionId, $codes, $decision, $rewriteCount, hash('sha256', $draft)]);

        return [
            'approved'   => !$violations,
            'decision'   => $decision,
            'violations' => $violations,
            'flags'      => $flags,
            'hard'       => (bool) array_intersect($violations, self::HARD_RULES),
            'rewrites'   => $rewriteCount,
            'fallback'   => $this->fallbackFor($mode, $level),
        ];
    }
}
