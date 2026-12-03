<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
Database::init();

$llm = new GeminiClient();
$rag = new RagService($llm);

// Mỗi phần tử: tên tài liệu, chương, nội dung
$docs = [
    [
        'name'    => 'Bài giảng Python cơ bản',
        'chapter' => 'Chương 1: Số và toán tử',
        'content' => "Số chẵn là số nguyên chia hết cho 2, tức là chia cho 2 dư 0. Ví dụ: 0, 2, 4, 6.\n\n"
                   . "Số lẻ là số nguyên chia cho 2 dư 1. Ví dụ: 1, 3, 5, 7.\n\n"
                   . "Toán tử % trong Python là phép lấy phần dư. Biểu thức x % 2 == 0 cho kết quả True khi x là số chẵn.",
    ],
    [
        'name'    => 'Bài giảng Python cơ bản',
        'chapter' => 'Chương 2: Vòng lặp và danh sách',
        'content' => "Vòng lặp for duyệt qua từng phần tử của một danh sách. Cú pháp: for x in a: rồi viết các lệnh bên trong.\n\n"
                   . "Biến tích lũy (accumulator) là biến bắt đầu từ giá trị ban đầu, ví dụ tong = 0, rồi được cộng dần trong vòng lặp.\n\n"
                   . "Muốn cộng có điều kiện, đặt lệnh if bên trong vòng lặp để chỉ xử lý những phần tử thỏa điều kiện.",
    ],
    [
        'name'    => 'Bài giảng Python cơ bản',
        'chapter' => 'Chương 3: Nhập xuất dữ liệu',
        'content' => "Hàm input() đọc một dòng chữ từ bàn phím và trả về kiểu chuỗi. Cần dùng int() để đổi sang số nguyên.\n\n"
                   . "Để đọc nhiều số trên một dòng, có thể dùng input().split() để tách chuỗi thành các phần, rồi đổi từng phần sang int.\n\n"
                   . "Hàm print() in kết quả ra màn hình.",
    ],
];

$db = Database::conn();
$tong = 0;
for ($i = 0; $i < count($docs); $i++) {
    $d = $docs[$i];
    // Xóa đoạn cũ cùng tên + chương để chạy lại không bị trùng
    $xoa = $db->prepare('DELETE FROM doc_chunks WHERE doc_id = ? AND chapter = ?');
    $xoa->execute([$d['name'], $d['chapter']]);
    $tong += $rag->ingest($d['name'], $d['content'], $d['chapter'], $i + 1);
}
echo "Đã nạp $tong đoạn tài liệu.\n";