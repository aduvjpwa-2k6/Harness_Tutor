<?php
declare(strict_types=1);

final class GeminiClient
{
    private string $key;

    public function __construct()
    {
        $this->key = trim((string) cfg('GEMINI_API_KEY', ''));
    }

    private function request(string $url, array $payload, ?int $timeout = null): array
    {
        if ($this->key === '') {
            throw new RuntimeException('Chưa cấu hình GEMINI_API_KEY trong file .env.');
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP chưa bật extension cURL.');
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Không thể chuyển dữ liệu gửi Gemini thành JSON.');
        }

        $connectTimeout = max(5, (int) cfg('GEMINI_CONNECT_TIMEOUT_SECONDS', 15));
        $requestTimeout = max(5, $timeout ?? (int) cfg('GEMINI_TIMEOUT_SECONDS', 90));

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Không khởi tạo được kết nối cURL.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $this->key,
            ],
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $requestTimeout,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $body = curl_exec($ch);
        $error = curl_error($ch);
        $errorCode = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $totalTime = (float) curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        curl_close($ch);

        if ($body === false) {
            $hint = '';
            if ($errorCode === CURLE_OPERATION_TIMEDOUT) {
                $hint = ' Hết thời gian chờ; hãy kiểm tra mạng/DNS hoặc trạng thái dịch vụ Google.';
            } elseif ($errorCode === CURLE_COULDNT_RESOLVE_HOST) {
                $hint = ' Không phân giải được tên miền Google; hãy kiểm tra DNS.';
            } elseif ($errorCode === CURLE_COULDNT_CONNECT) {
                $hint = ' Không thiết lập được kết nối HTTPS; hãy kiểm tra tường lửa hoặc mạng.';
            }

            throw new RuntimeException(
                'Lỗi kết nối Gemini (cURL ' . $errorCode . '): ' . $error
                . '. Thời gian: ' . round($totalTime, 2) . ' giây.' . $hint
            );
        }

        $data = json_decode($body, true);
        if ($status < 200 || $status >= 300) {
            $message = is_array($data) ? ($data['error']['message'] ?? 'Không có thông tin lỗi') : 'Phản hồi không phải JSON';
            throw new RuntimeException('Gemini API HTTP ' . $status . ': ' . $message);
        }

        if (!is_array($data)) {
            throw new RuntimeException('Gemini trả dữ liệu JSON không hợp lệ.');
        }

        return $data;
    }

    public function generate(string $prompt, float $temperature = 0.3): string
    {
        $model = trim((string) cfg('GEMINI_MODEL', 'gemini-3.5-flash-lite'));
        $model = preg_replace('/^models\//', '', $model);
        if ($model === '') {
            throw new RuntimeException('GEMINI_MODEL đang để trống trong .env.');
        }

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
        $data = $this->request($url, [
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $prompt]],
            ]],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => 1800,
            ],
        ]);

        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        $text = '';
        foreach ($parts as $part) {
            if (isset($part['text'])) {
                $text .= $part['text'];
            }
        }

        if (trim($text) === '') {
            $reason = $data['promptFeedback']['blockReason'] ?? null;
            throw new RuntimeException($reason
                ? 'Gemini không tạo câu trả lời vì yêu cầu bị chặn: ' . $reason
                : 'Gemini không trả về nội dung văn bản.');
        }

        return trim($text);
    }

    public function embed(string $text): ?array
    {
        if ($this->key === '') {
            return null;
        }

        $model = trim((string) cfg('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'));
        $model = preg_replace('/^models\//', '', $model);
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':embedContent';

        // Embedding là phần bổ trợ; timeout ngắn để RAG có thể chuyển sang tìm kiếm từ khóa.
        $timeout = max(5, (int) cfg('GEMINI_EMBEDDING_TIMEOUT_SECONDS', 20));
        $data = $this->request($url, [
            'model' => 'models/' . $model,
            'content' => ['parts' => [['text' => $text]]],
            'outputDimensionality' => 768,
        ], $timeout);

        $values = $data['embedding']['values'] ?? null;
        return is_array($values) ? $values : null;
    }
}
