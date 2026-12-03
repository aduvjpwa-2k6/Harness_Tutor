<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

if ((string) cfg('GEMINI_API_KEY', '') === '') {
    fwrite(STDERR, "Chưa có GEMINI_API_KEY trong .env\n");
    exit(1);
}

try {
    $client = new GeminiClient();
    $answer = $client->generate('Trả lời đúng một từ: OK', 0.0);
    echo "Gemini kết nối thành công. Phản hồi: " . $answer . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Gemini kiểm tra thất bại: " . $e->getMessage() . "\n");
    exit(1);
}
