<?php
declare(strict_types=1);

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function read_json(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : [];
}
function uuid4(): string {
    $d = random_bytes(16); $d[6] = chr((ord($d[6]) & 0x0f) | 0x40); $d[8] = chr((ord($d[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($d), 4));
}
function clean_text(string $s, int $max = 12000): string {
    return mb_substr(trim($s), 0, $max);
}
function log_tool(?string $sessionId, string $name, array $args, mixed $result, int $ms): void {
    $q = Database::conn()->prepare("INSERT INTO tool_calls(session_id,name,arguments,result,latency_ms) VALUES(?,?,?,?,?)");
    $q->execute([$sessionId, $name, json_encode($args, JSON_UNESCAPED_UNICODE), json_encode($result, JSON_UNESCAPED_UNICODE), $ms]);
}
function require_admin(): void {
    $given = $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '';
    $expected = (string)cfg('ADMIN_TOKEN', 'change-this-admin-token');
    if ($expected === 'change-this-admin-token' || !hash_equals($expected, $given)) json_response(['error'=>'Không có quyền quản trị. Hãy cấu hình ADMIN_TOKEN và gửi X-Admin-Token.'], 403);
}
