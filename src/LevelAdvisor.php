<?php
declare(strict_types=1);

/**
 * Bộ đánh giá tiến độ: tự động NÂNG hoặc HẠ mức gợi ý (L0–L3) sau mỗi lượt chat.
 *
 * Nguyên tắc: harness quyết định mức bằng luật cố định, KHÔNG để mô hình ngôn ngữ tự nâng mức
 * (đúng với prompts/tutor.md: "Không tự nâng mức"). Mô hình chỉ nhận mức mới rồi trả lời theo mức đó.
 *
 * Mỗi lượt chat, hệ thống nhìn vào 4 tín hiệu:
 *   1. Kết quả chạy thử mã trong ô soạn mã (CodeProbe): cú pháp lỗi < lỗi chạy < sai đáp án < đạt ví dụ công khai.
 *   2. Mã có thay đổi so với lượt trước không (hỏi lại mà không sửa mã = đang kẹt).
 *   3. Người học có nói "em bí / không hiểu..." hoặc "em hiểu rồi..." không.
 *   4. Đã hỏi bao nhiêu lượt ở mức hiện tại mà chưa tiến triển (hỏi quanh quẩn).
 *
 * Từ đó tính 2 con số lưu trong bảng level_events:
 *   - stuck_score     : điểm "bị kẹt" cộng dồn; đủ ngưỡng thì NÂNG 1 mức.
 *   - progress_streak : số lượt tiến bộ liên tiếp; đủ ngưỡng thì HẠ 1 mức.
 * Mỗi lần đổi mức, hai số này về 0 và có thời gian chờ (cooldown) để mức không nhảy lên xuống liên tục.
 *
 * Giới hạn an toàn:
 *   - Tự động chỉ nâng tới L3. L4 (lời giải mẫu) vẫn phải do giảng viên cho phép + người học yêu cầu rõ.
 *   - Nếu đang ở L4 mà người học tiến bộ thì được hạ về L3.
 *   - Tin nhắn dụ bỏ qua luật (R7) không bao giờ được tính là "bị kẹt" để nâng mức.
 */
final class LevelAdvisor {
    /** Mức cao nhất mà hệ thống tự nâng tới. */
    public const MAX_AUTO_LEVEL = 3;

    /** Thứ hạng kết quả chạy thử; càng cao càng gần đúng. null = không biết (không có mã, sandbox tắt...). */
    private const STATE_RANK = [
        'compile_error' => 0,
        'runtime_error' => 1,
        'timeout'       => 1,
        'wrong_answer'  => 2,
        'passed'        => 3,
    ];

    /** Từ khóa người học báo đang bí. Dùng lookaround thay cho \b vì \b không hiểu chữ có dấu. */
    private const STUCK_PHRASES = [
        'không biết', 'khong biet', 'không hiểu', 'khong hieu', 'bế tắc', 'be tac', 'bí quá', 'bị bí', 'đang bí', 'em bí', 'tôi bí', 'mình bí',
        'không làm được', 'khong lam duoc', 'không ra', 'mãi không', 'vẫn sai', 'vẫn không', 'vẫn chưa', 'khó quá', 'chịu rồi', 'chịu thua',
        'gợi ý thêm', 'gợi ý rõ hơn', 'gợi ý cụ thể', 'chi tiết hơn', 'rõ hơn được không', 'nói rõ hơn', 'không biết bắt đầu', 'chưa hiểu',
    ];

    /** Từ khóa người học báo đã hiểu / tự tin. */
    private const CONFIDENT_PHRASES = [
        'em hiểu rồi', 'tôi hiểu rồi', 'mình hiểu rồi', 'hiểu rồi', 'em biết rồi', 'à em nhớ ra', 'em nghĩ ra rồi', 'nghĩ ra rồi',
        'em làm được rồi', 'để em tự', 'để mình tự', 'em tự làm', 'em tự thử', 'ra rồi ạ', 'đã chạy đúng', 'chạy đúng rồi',
    ];

    private PDO $db;

    public function __construct() {
        $this->db = Database::conn();
    }

    /** Bật/tắt toàn bộ cơ chế tự động (LEVEL_AUTO_ENABLED=false trong .env để tắt). */
    public function enabled(): bool {
        return cfg_bool('LEVEL_AUTO_ENABLED', true);
    }

    /** Đổi kết quả chạy thử thành thứ hạng số, hoặc null nếu chưa biết. */
    public static function rankOf(string $state): ?int {
        return self::STATE_RANK[$state] ?? null;
    }

    /** Băm mã sau khi chuẩn hóa xuống dòng và khoảng trắng cuối dòng, để so "mã có đổi không". */
    public static function hashCode(string $code): string {
        $c = str_replace("\r\n", "\n", $code);
        $c = (string) preg_replace('/[ \t]+$/m', '', $c);
        $c = trim($c);
        return $c === '' ? '' : hash('sha256', $c);
    }

    /** Tin nhắn có chứa một trong các cụm từ không (so khớp không phân biệt hoa thường, có ranh giới chữ). */
    private function hasPhrase(string $message, array $phrases): bool {
        $m = mb_strtolower($message);
        for ($i = 0; $i < count($phrases); $i++) {
            $p = preg_quote($phrases[$i], '/');
            if (preg_match('/(?<![\p{L}])' . $p . '(?![\p{L}])/u', $m)) return true;
        }
        return false;
    }

    /** Trạng thái sau lượt gần nhất của phiên (hàng mới nhất trong level_events). */
    private function state(string $sessionId): array {
        $q = $this->db->prepare("SELECT stuck_score, progress_streak, turns_at_level, last_rank, code_hash FROM level_events WHERE session_id=? ORDER BY id DESC LIMIT 1");
        $q->execute([$sessionId]);
        $r = $q->fetch();
        if (!$r) return ['stuck' => 0, 'streak' => 0, 'turns' => 0, 'rank' => null, 'hash' => ''];
        return [
            'stuck'  => (int) $r['stuck_score'],
            'streak' => (int) $r['progress_streak'],
            'turns'  => (int) $r['turns_at_level'],
            'rank'   => $r['last_rank'] === null ? null : (int) $r['last_rank'],
            'hash'   => (string) $r['code_hash'],
        ];
    }

    /** Ghi một dòng vào level_events (vừa là nhật ký để báo cáo, vừa là trạng thái cho lượt sau). */
    private function insert(string $sessionId, string $source, string $action, int $before, int $after, string $reason, array $signals, array $st): void {
        $q = $this->db->prepare("INSERT INTO level_events(session_id,source,action,level_before,level_after,reason,signals,stuck_score,progress_streak,turns_at_level,last_rank,code_hash) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)");
        $q->execute([
            $sessionId, $source, $action, $before, $after, $reason,
            json_encode($signals, JSON_UNESCAPED_UNICODE),
            $st['stuck'], $st['streak'], $st['turns'], $st['rank'], $st['hash'],
        ]);
    }

    /**
     * Đánh giá một lượt chat và (nếu cần) cập nhật hint_level trong bảng sessions.
     *
     * @param array  $session  Hàng của bảng sessions (trước khi đổi mức).
     * @param string $message  Tin nhắn người học.
     * @param string $code     Mã trong ô soạn mã.
     * @param array  $probe    Kết quả CodeProbe::run (có khóa 'state'), hoặc [] nếu không có.
     * @return array {level, changed, direction: up|down|none, reason, signals}
     */
    public function assess(array $session, string $message, string $code, array $probe): array {
        $level = (int) $session['hint_level'];
        $none = ['level' => $level, 'changed' => false, 'direction' => 'none', 'reason' => '', 'signals' => []];
        if ($session['mode'] !== 'tutor' || !$this->enabled()) return $none;

        $sid = (string) $session['id'];
        $st = $this->state($sid);

        $upThreshold = (int) cfg('LEVEL_UP_THRESHOLD', 3);   // điểm kẹt cần để nâng
        $minTurns    = (int) cfg('LEVEL_MIN_TURNS', 2);      // tối thiểu số lượt ở mức này trước khi được nâng
        $longTurns   = (int) cfg('LEVEL_LONG_TURNS', 4);     // hỏi từng này lượt mà chưa tiến triển thì bắt đầu tính là quanh quẩn
        $downStreak  = (int) cfg('LEVEL_DOWN_STREAK', 2);    // số điểm tiến bộ liên tiếp để hạ

        // ---- Thu thập tín hiệu ----
        $probeState = (string) ($probe['state'] ?? 'no_code');
        $rank = self::rankOf($probeState);
        $hash = self::hashCode($code);
        $passed = $probeState === 'passed';
        $improved = $rank !== null && $st['rank'] !== null && $rank > $st['rank'];
        $codeSame = $hash !== '' && $hash === $st['hash'];
        $stalled = $rank !== null && $st['rank'] !== null && $rank <= $st['rank'] && !$passed;
        $helpAsk = $this->hasPhrase($message, self::STUCK_PHRASES);
        $confident = $this->hasPhrase($message, self::CONFIDENT_PHRASES);
        $injection = Supervisor::detectInjection($message);
        // Lượt đầu sau khi vừa đổi mức: cho mức mới một cơ hội, không phạt "mã chưa đổi".
        $fresh = $st['turns'] === 0;

        $turns = $st['turns'] + 1;
        $stuck = $st['stuck'];
        $streak = $st['streak'];
        $why = [];

        // ---- Cập nhật điểm ----
        if ($injection) {
            // Dụ bỏ qua luật: không tính là kẹt, cũng không tính là tiến bộ.
        } elseif ($passed || $improved) {
            $streak += $passed ? 2 : 1;
            $stuck = 0;
            $why[] = $passed ? 'mã của em đã đạt các ví dụ công khai' : 'kết quả chạy mã của em đã tốt hơn lượt trước';
        } else {
            $streak = 0;
            if (!$fresh && $stalled) { $stuck += 1; $why[] = 'kết quả chạy mã chưa cải thiện'; }
            if (!$fresh && $codeSame) { $stuck += 1; $why[] = 'mã chưa thay đổi so với lượt trước'; }
            if ($helpAsk) { $stuck += 2; $why[] = 'em cho biết đang bí'; }
            if ($turns >= $longTurns) { $stuck += 1; $why[] = 'đã hỏi ' . $turns . ' lượt ở mức này mà chưa tiến triển'; }
        }
        if ($confident && !$injection && !$helpAsk) {
            $streak += 1;
            if (!in_array('em cho biết đã nắm được hướng làm', $why, true)) $why[] = 'em cho biết đã nắm được hướng làm';
        }

        // ---- Quyết định ----
        $action = 'keep';
        $newLevel = $level;
        if ($injection) {
            // giữ nguyên
        } elseif ($stuck >= $upThreshold && $turns >= $minTurns && $level < self::MAX_AUTO_LEVEL) {
            $action = 'up';
            $newLevel = $level + 1;
        } elseif ($level >= 1 && $streak >= $downStreak) {
            $action = 'down';
            $newLevel = $level - 1;
        }

        $reason = '';
        if ($action !== 'keep') {
            $reason = implode('; ', $why);
            $this->db->prepare("UPDATE sessions SET hint_level=? WHERE id=?")->execute([$newLevel, $sid]);
            // Đổi mức: reset bộ đếm, bắt đầu lại thời gian chờ.
            $stuck = 0; $streak = 0; $turns = 0;
        }

        $signals = [
            'probe_state' => $probeState, 'rank' => $rank, 'prev_rank' => $st['rank'],
            'code_same' => $codeSame, 'improved' => $improved, 'stalled' => $stalled,
            'help_ask' => $helpAsk, 'confident' => $confident, 'injection' => $injection, 'fresh' => $fresh,
        ];
        $this->insert($sid, 'chat', $action, $level, $newLevel, $reason,
            $signals, ['stuck' => $stuck, 'streak' => $streak, 'turns' => $turns, 'rank' => $rank ?? $st['rank'], 'hash' => $hash !== '' ? $hash : $st['hash']]);

        return ['level' => $newLevel, 'changed' => $action !== 'keep', 'direction' => $action === 'keep' ? 'none' : $action, 'reason' => $reason, 'signals' => $signals];
    }

    /**
     * Ghi nhận một lần đổi mức do nguồn khác (nộp bài sai, bấm nút xin gợi ý) hoặc một lần nộp bài không đổi mức,
     * để lượt chat sau có mốc so sánh đúng (mã và kết quả của lần nộp) và bộ đếm được reset khi mức đổi.
     */
    public function noteExternal(string $sessionId, string $source, int $before, int $after, string $reason, string $code = '', ?string $status = null): void {
        $st = $this->state($sessionId);
        $rank = $status !== null ? self::rankOf($status) : null;
        if ($rank !== null) $st['rank'] = $rank;
        $hash = self::hashCode($code);
        if ($hash !== '') $st['hash'] = $hash;
        if ($after !== $before) { $st['stuck'] = 0; $st['streak'] = 0; $st['turns'] = 0; }
        $this->insert($sessionId, $source, $after > $before ? 'up' : ($after < $before ? 'down' : 'keep'), $before, $after, $reason, ['status' => $status], $st);
    }
}
