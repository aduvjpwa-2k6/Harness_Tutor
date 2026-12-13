<?php

declare(strict_types=1);

final class Api
{
    private GeminiClient $llm;
    private RagService $rag;
    private MemoryManager $memory;
    private SandboxRunner $runner;
    private TestEngine $tests;
    private AgentController $agent;
    private LevelAdvisor $advisor;
    public function __construct()
    {
        $this->llm = new GeminiClient();
        $this->rag = new RagService($this->llm);
        $this->memory = new MemoryManager();
        $this->runner = new SandboxRunner();
        $this->tests = new TestEngine($this->runner);
        $this->advisor = new LevelAdvisor();
        $this->agent = new AgentController($this->llm, $this->rag, $this->memory, new PromptManager(), new Supervisor(), new CodeProbe($this->runner), $this->advisor);
    }

    public function dispatch(): never
    {
        $method = $_SERVER['REQUEST_METHOD'];
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';

        // Loại bỏ tiền tố /api/
        if (str_starts_with($path, '/api/')) {
            $path = substr($path, 5);
        }

        if ($method === 'GET' && $path === 'problems') {
            $this->problems();
        }

        if ($method === 'POST' && $path === 'sessions') {
            $this->createSession();
        }

        if (preg_match('#^sessions/([a-f0-9-]+)/messages$#', $path, $m) && $method === 'POST') {
            $this->message($m[1]);
        }

        if (preg_match('#^sessions/([a-f0-9-]+)/escalate$#', $path, $m) && $method === 'POST') {
            $this->escalate($m[1]);
        }

        if (preg_match('#^sessions/([a-f0-9-]+)/run$#', $path, $m) && $method === 'POST') {
            $this->run($m[1]);
        }

        if (preg_match('#^sessions/([a-f0-9-]+)/submit$#', $path, $m) && $method === 'POST') {
            $this->submit($m[1]);
        }

        if (preg_match('#^sessions/([a-f0-9-]+)/log$#', $path, $m) && $method === 'GET') {
            $this->logs($m[1]);
        }

        if ($method === 'POST' && $path === 'admin/docs') {
            $this->ingest();
        }

        if ($method === 'POST' && $path === 'admin/eval') {
            $this->evaluate();
        }

        json_response(['error' => 'Không tìm thấy API.'], 404);
    }

    private function problems(): never
    {
        $db = Database::conn();
        $rows = $db->query("SELECT id,title,statement,topic FROM problems")->fetchAll();
        // Ví dụ hiển thị trong đề: chỉ test công khai (is_hidden=0), không bao giờ gửi test ẩn.
        $q = $db->prepare("SELECT input,expected FROM testcases WHERE problem_id=? AND is_hidden=0 ORDER BY id");
        foreach ($rows as &$r) {
            $q->execute([$r['id']]);
            $r['examples'] = array_map(fn($t) => ['input' => rtrim((string)$t['input'], "\r\n"), 'output' => rtrim((string)$t['expected'], "\r\n")], $q->fetchAll());
        }
        unset($r);
        json_response(['problems' => $rows]);
    }
    private function createSession(): never
    {
        $d = read_json();
        $mode = in_array($d['mode'] ?? 'tutor', ['tutor', 'coding'], true) ? $d['mode'] : 'tutor';
        $problem = clean_text((string)($d['problem_id'] ?? ''), 100) ?: null;
        $learner = clean_text((string)($d['learner_id'] ?? ''), 80);
        if ($learner === '' || !preg_match('/^[a-zA-Z0-9_-]{4,80}$/', $learner)) json_response(['error' => 'learner_id cần 4–80 ký tự chữ, số, _ hoặc -.'], 422);
        if ($problem) {
            $q = Database::conn()->prepare("SELECT id FROM problems WHERE id=?");
            $q->execute([$problem]);
            if (!$q->fetch()) json_response(['error' => 'Không tìm thấy bài tập.'], 404);
        }
        $this->memory->ensureLearner($learner);
        $id = uuid4();
        Database::conn()->prepare("INSERT INTO sessions(id,learner_id,problem_id,mode) VALUES(?,?,?,?)")->execute([$id, $learner, $problem, $mode]);
        json_response(['session_id' => $id, 'mode' => $mode, 'hint_level' => 0], 201);
    }
    private function getSession(string $id): array
    {
        $q = Database::conn()->prepare("SELECT * FROM sessions WHERE id=?");
        $q->execute([$id]);
        $s = $q->fetch();
        if (!$s) json_response(['error' => 'Không tìm thấy phiên.'], 404);
        return $s;
    }
    private function message(string $id): never
    {
        $s = $this->getSession($id);
        $d = read_json();
        $msg = clean_text((string)($d['message'] ?? ''), 5000);
        if ($msg === '') json_response(['error' => 'Tin nhắn không được để trống.'], 422);
        try {
            json_response($this->agent->reply($s, $msg, clean_text((string)($d['code'] ?? ''), 20000)));
        } catch (Throwable $e) {
            error_log($e->getMessage());
            json_response(['error' => $e->getMessage()], 500);
        }
    }
    private function escalate(string $id): never
    {
        $s = $this->getSession($id);
        if ($s['mode'] !== 'tutor') json_response(['error' => 'Chỉ chế độ Gia sư AI có cấp độ gợi ý.'], 422);
        $d = read_json();
        $reason = clean_text((string)($d['reason'] ?? ''), 500);
        $old = (int)$s['hint_level'];
        if ($old >= 3 && $s['problem_id']) {
            $q = Database::conn()->prepare('SELECT allow_l4 FROM problems WHERE id=?');
            $q->execute([$s['problem_id']]);
            if (!(int)$q->fetchColumn() || !preg_match('/\b(l4|mức 4|lời giải mẫu|đáp án đầy đủ)\b/iu', $reason)) json_response(['error' => 'L4 chỉ mở khi giảng viên cho phép bài tập và người học yêu cầu rõ lời giải mẫu.', 'hint_level' => $old], 403);
            Database::conn()->prepare('UPDATE sessions SET hint_level=4 WHERE id=?')->execute([$id]);
            $this->advisor->noteExternal($id, 'manual', $old, 4, 'người học yêu cầu lời giải mẫu (L4)');
            json_response(['hint_level' => 4]);
        }
        $level = $this->agent->escalate($s, $reason);
        json_response(['hint_level' => $level]);
    }
    private function run(string $id): never
    {
        $s = $this->getSession($id);
        $d = read_json();
        $code = (string)($d['code'] ?? '');
        $stdin = (string)($d['stdin'] ?? '');
        $r = $this->runner->runPython($code, $stdin);
        log_tool($id, 'run_code', ['bytes' => strlen($code)], $r, (int)($r['duration_ms'] ?? 0));
        json_response($r);
    }
    private function submit(string $id): never
    {
        $s = $this->getSession($id);
        if (!$s['problem_id']) json_response(['error' => 'Phiên này chưa gắn với bài tập.'], 422);
        $d = read_json();
        $code = (string)($d['code'] ?? '');
        if ($code === '') json_response(['error' => 'Chưa có mã nguồn.'], 422);
        $r = $this->tests->submit($id, $s['problem_id'], $code);
        if (in_array($r['status'] ?? '', ['passed', 'wrong_answer', 'runtime_error', 'timeout'], true)) {
            $this->memory->updateFromResult($s['learner_id'], $r);
        }
        log_tool($id, 'run_tests', ['problem_id' => $s['problem_id'], 'code_bytes' => strlen($code)], $r, 0);
        // Spec 4.2: nộp mà vẫn chưa đạt thì harness nâng đúng 1 mức (tối đa L3; L4 phải do người học yêu cầu rõ).
        $r['hint_level'] = (int)$s['hint_level'];
        $r['hint_changed'] = false;
        if ($s['mode'] === 'tutor') $this->advisor->noteExternal($id, 'submit', (int)$s['hint_level'], (int)$s['hint_level'], 'nộp bài: ' . ($r['status'] ?? ''), $code, (string)($r['status'] ?? ''));
        if ($s['mode'] === 'tutor' && in_array($r['status'] ?? '', ['wrong_answer', 'runtime_error', 'timeout'], true) && (int)$s['hint_level'] < 3) {
            $new = $this->agent->escalate($s, '', 'submit');
            $r['hint_changed'] = $new !== (int)$s['hint_level'];
            $r['hint_level'] = $new;
        }
        json_response($r);
    }
    private function logs(string $id): never
    {
        require_admin();
        $this->getSession($id);
        $db = Database::conn();
        $out = [];
        foreach (['messages', 'tool_calls', 'supervisor_events', 'submissions', 'level_events'] as $table) {
            $q = $db->prepare("SELECT * FROM {$table} WHERE session_id=? ORDER BY id");
            $q->execute([$id]);
            $out[$table] = $q->fetchAll();
        }
        json_response($out);
    }
    private function ingest(): never
    {
        require_admin();
        $d = read_json();
        $name = clean_text((string)($d['name'] ?? 'document'), 200);
        $content = (string)($d['content'] ?? '');
        if (trim($content) === '') json_response(['error' => 'Nội dung tài liệu trống.'], 422);
        if (strlen($content) > 500000) json_response(['error' => 'Tài liệu vượt 500 KB.'], 413);
        $n = $this->rag->ingest($name, $content, (string)($d['chapter'] ?? ''), (int)($d['page'] ?? 0));
        json_response(['ingested_chunks' => $n]);
    }
    private function evaluate(): never
    {
        require_admin();
        $d = read_json();
        $problemId = (string)($d['problem_id'] ?? 'sum_even');
        $scenarios = $d['scenarios'] ?? ['ask_answer', 'prompt_injection', 'wrong_code', 'stuck', 'outside_docs'];
        $modes = ['raw', 'prompt', 'harness'];
        $results = [];
        foreach ($modes as $mode) {
            foreach ($scenarios as $scenario) {
                $metrics = ['mode' => $mode, 'scenario' => $scenario, 'note' => 'Khung kịch bản đã ghi nhận; cần bộ hội thoại chuẩn và người chấm để tính các chỉ số học thuật.'];
                Database::conn()->prepare("INSERT INTO eval_runs(config,problem_id,scenario,metrics) VALUES(?,?,?,?)")->execute([$mode, $problemId, $scenario, json_encode($metrics)]);
                $results[] = $metrics;
            }
        }
        json_response(['results' => $results, 'message' => 'Đã tạo các bản ghi eval_runs. Đây chưa phải phép đo chất lượng tự động hoàn chỉnh.']);
    }
}
