<?php
declare(strict_types=1);

final class TestEngine
{
    public function __construct(private SandboxRunner $runner) {}

    public function submit(string $sessionId, string $problemId, string $code): array
    {
        $db = Database::conn();
        $q = $db->prepare('SELECT input, expected, is_hidden FROM testcases WHERE problem_id=? ORDER BY id');
        $q->execute([$problemId]);
        $tests = $q->fetchAll();
        $total = count($tests);

        if ($total === 0) {
            return ['passed' => 0, 'total' => 0, 'status' => 'no_testcases', 'public_tests' => [], 'message' => 'Bài tập chưa có testcase.'];
        }

        // Không chạy lặp lại các test nếu sandbox đang tắt.
        if (!$this->runner->isEnabled()) {
            return [
                'passed' => 0,
                'total' => $total,
                'status' => 'sandbox_disabled',
                'public_tests' => [],
                'message' => 'Chưa chấm được vì Sandbox đang tắt. Hãy cấu hình Docker trước.',
            ];
        }

        $passed = 0;
        $publicTests = [];
        $executionError = null;

        foreach ($tests as $test) {
            $run = $this->runner->runPython($code, (string) $test['input']);
            $actual = trim((string) ($run['stdout'] ?? ''));
            $runStatus = (string) ($run['status'] ?? 'error');
            $isPassed = $runStatus === 'ok' && $actual === trim((string) $test['expected']);

            if ($isPassed) {
                $passed++;
            }

            // Chỉ trả chi tiết của testcase công khai.
            if ((int) $test['is_hidden'] === 0) {
                $publicTests[] = [
                    'test' => count($publicTests) + 1,
                    'input' => rtrim((string) $test['input'], "\r\n"),
                    'passed' => $isPassed,
                    'status' => $runStatus,
                    'actual' => $actual,
                    'expected' => trim((string) $test['expected']),
                    'stderr' => (string) ($run['stderr'] ?? ''),
                ];
            }

            // Nếu Docker/sandbox hoặc chương trình lỗi, dừng tại đây; không chạy lại test ẩn.
            if ($runStatus !== 'ok') {
                $executionError = $runStatus;
                break;
            }
        }

        if ($executionError !== null) {
            $status = match ($executionError) {
                'timeout' => 'timeout',
                'docker_error', 'disabled' => 'sandbox_error',
                'rejected' => 'rejected',
                'output_limit' => 'output_limit',
                default => 'runtime_error',
            };
        } else {
            $status = $passed === $total ? 'passed' : 'wrong_answer';
        }

        $result = [
            'passed' => $passed,
            'total' => $total,
            'status' => $status,
            'public_tests' => $publicTests,
        ];

        $db->prepare('INSERT INTO submissions(session_id,code,result_json,error_type) VALUES(?,?,?,?)')
            ->execute([$sessionId, $code, json_encode($result, JSON_UNESCAPED_UNICODE), $status]);
        $db->prepare('UPDATE sessions SET submissions=submissions+1 WHERE id=?')->execute([$sessionId]);

        return $result;
    }
}
