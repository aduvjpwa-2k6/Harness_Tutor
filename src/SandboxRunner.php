<?php
declare(strict_types=1);

final class SandboxRunner
{
    public function isEnabled(): bool
    {
        return cfg_bool('SANDBOX_ENABLED', false);
    }

    public function runPython(string $code, string $stdin = ''): array
    {
        if (!$this->isEnabled()) {
            return [
                'status' => 'disabled',
                'stdout' => '',
                'stderr' => 'Sandbox đang tắt. Hãy cài Docker, build image và đặt SANDBOX_ENABLED=true.',
                'exit_code' => -1,
            ];
        }

        $maxCode = (int) cfg('MAX_CODE_BYTES', 20000);
        $maxInput = (int) cfg('MAX_STDIN_BYTES', 20000);
        if (strlen($code) > $maxCode) {
            return $this->result('rejected', '', 'Mã nguồn vượt giới hạn kích thước.', -1);
        }
        if (strlen($stdin) > $maxInput) {
            return $this->result('rejected', '', 'Dữ liệu đầu vào vượt giới hạn kích thước.', -1);
        }
        if (!function_exists('proc_open')) {
            return $this->result('error', '', 'PHP proc_open đang bị tắt trong php.ini.', -1);
        }

        // Truyền mã qua tham số base64, stdin chỉ dành cho input() của chương trình.
        // Không bind-mount thư mục trên Windows: tránh lỗi quyền đọc thư mục tạm trong Docker.
        $encodedCode = base64_encode($code);
        $pythonBootstrap = "import base64;exec(compile(base64.b64decode('" . $encodedCode . "'), '<student>', 'exec'))";

        $image = (string) cfg('SANDBOX_IMAGE', 'aim-code-runner:latest');
        $timeout = max(1, (int) cfg('SANDBOX_TIMEOUT', 5));
        $memory = (string) cfg('SANDBOX_MEMORY', '128m');
        $cpus = (string) cfg('SANDBOX_CPUS', '0.5');
        $pids = max(8, (int) cfg('SANDBOX_PIDS', 32));
        $maxOutput = max(1024, (int) cfg('MAX_OUTPUT_BYTES', 12000));

        // Đặt tên riêng cho container để còn dừng được nó khi quá giờ (proc_terminate chỉ tắt lệnh docker, không tắt container).
        $name = 'aim-run-' . bin2hex(random_bytes(6));
        $command = [
            'docker', 'run', '--rm', '--pull=never', '-i',
            '--name', $name,
            '--network', 'none',
            '--read-only',
            '--memory', $memory,
            '--memory-swap', $memory,
            '--cpus', $cpus,
            '--pids-limit', (string) $pids,
            '--cap-drop', 'ALL',
            '--security-opt', 'no-new-privileges:true',
            '--user', '65534:65534',
            '--tmpfs', '/tmp:rw,noexec,nosuid,nodev,size=16m',
            $image,
            'python', '-I', '-c', $pythonBootstrap,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            return $this->result('docker_error', '', 'Không khởi chạy được Docker CLI. Hãy kiểm tra Docker Desktop và PATH của PHP.', -1);
        }

        stream_set_blocking($pipes[0], false);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $start = microtime(true);
        $stdout = '';
        $stderr = '';
        $inputOffset = 0;
        $inputLength = strlen($stdin);
        $inputClosed = false;
        $timedOut = false;
        $outputLimited = false;
        $exitCode = -1;

        do {
            // Ghi input theo từng phần đồng thời đọc output để tránh deadlock pipe.
            if (!$inputClosed) {
                if ($inputOffset < $inputLength) {
                    $piece = substr($stdin, $inputOffset, 4096);
                    $written = @fwrite($pipes[0], $piece);
                    if ($written !== false && $written > 0) {
                        $inputOffset += $written;
                    }
                }
                if ($inputOffset >= $inputLength) {
                    fclose($pipes[0]);
                    $inputClosed = true;
                }
            }

            $stdout .= stream_get_contents($pipes[1]) ?: '';
            $stderr .= stream_get_contents($pipes[2]) ?: '';

            if (strlen($stdout) + strlen($stderr) > $maxOutput) {
                $outputLimited = true;
                @proc_terminate($process, 9);
                break;
            }

            $processStatus = proc_get_status($process);
            if (!$processStatus['running']) {
                $exitCode = (int) $processStatus['exitcode'];
                break;
            }

            if (microtime(true) - $start > $timeout + 3) {
                $timedOut = true;
                @proc_terminate($process, 9);
                break;
            }

            usleep(20000);
        } while (true);

        if ($timedOut || $outputLimited) {
            $this->killContainer($name);
        }
        if (!$inputClosed) {
            fclose($pipes[0]);
        }
        $stdout .= stream_get_contents($pipes[1]) ?: '';
        $stderr .= stream_get_contents($pipes[2]) ?: '';
        fclose($pipes[1]);
        fclose($pipes[2]);
        $closeCode = proc_close($process);
        if ($exitCode < 0 && $closeCode >= 0) {
            $exitCode = $closeCode;
        }

        $duration = (int) ((microtime(true) - $start) * 1000);
        $stdout = substr($stdout, 0, $maxOutput);
        $stderr = substr($stderr, 0, $maxOutput);

        if ($timedOut) {
            return $this->result('timeout', $stdout, 'Chương trình vượt quá giới hạn ' . $timeout . ' giây.', $exitCode, $duration);
        }
        if ($outputLimited) {
            return $this->result('output_limit', $stdout, 'Chương trình tạo quá nhiều dữ liệu đầu ra và đã bị dừng.', $exitCode, $duration);
        }

        // Phân biệt lỗi Docker với lỗi chạy Python.
        $dockerError = strtolower($stderr);
        if ($exitCode !== 0 && (
            str_contains($dockerError, 'docker: not found') ||
            str_contains($dockerError, 'is not recognized') ||
            str_contains($dockerError, 'cannot connect to the docker daemon') ||
            str_contains($dockerError, 'error during connect') ||
            str_contains($dockerError, 'failed to connect to the docker api') ||
            str_contains($dockerError, 'is the docker daemon running') ||
            str_contains($dockerError, 'dockerdesktoplinuxengine') ||
            str_contains($dockerError, 'no such image') ||
            str_contains($dockerError, 'pull access denied')
        )) {
            return $this->result('docker_error', $stdout, trim($stderr) ?: 'Docker chưa sẵn sàng hoặc chưa có image.', $exitCode, $duration);
        }

        return $this->result($exitCode === 0 ? 'ok' : 'runtime_error', $stdout, $stderr, $exitCode, $duration);
    }

    /** Buộc dừng và xóa container còn chạy (vòng lặp vô hạn, in vô hạn...). */
    private function killContainer(string $name): void
    {
        $p = @proc_open(['docker', 'rm', '-f', $name], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($p)) return;
        $t = microtime(true);
        while (microtime(true) - $t < 5) {
            if (!proc_get_status($p)['running']) break;
            usleep(50000);
        }
        foreach ($pipes as $pp) @fclose($pp);
        @proc_close($p);
    }

    private function result(string $status, string $stdout, string $stderr, int $exitCode, int $duration = 0): array
    {
        return [
            'status' => $status,
            'stdout' => $stdout,
            'stderr' => $stderr,
            'exit_code' => $exitCode,
            'duration_ms' => $duration,
        ];
    }
}
