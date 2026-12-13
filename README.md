# AI Coding Mentor (PHP thuần)

Bản demo học thuật gồm Gia sư AI, Trợ lý lập trình, RAG, SQLite, Python Sandbox và chấm testcase.

## 1. Yêu cầu

- PHP 8.1 trở lên; bật `curl`, `mbstring`, `pdo_sqlite`, `sqlite3`.
- Gemini API key.
- Docker Desktop chỉ cần thiết khi muốn chạy Python hoặc chấm testcase.

## 2. Cài đặt trên Laragon / Windows

1. Giải nén dự án vào `C:\laragon\www\AI-Coding-Mentor-PHP`.
2. Sao chép `.env.example` thành `.env` (hai file nằm cùng thư mục).
3. Mở `.env`, điền `GEMINI_API_KEY`. Không đưa `.env` lên Git hoặc gửi cho người khác.
4. Mở Terminal tại thư mục dự án và chạy khởi tạo dữ liệu:

   ```powershell
   php scripts/init_db.php
   ```

5. Chạy website bằng PHP built-in server:

   ```powershell
   php -S 127.0.0.1:8000 -t public public/router.php
   ```

6. Mở `http://127.0.0.1:8000`. Giữ terminal đang chạy. Dừng server bằng `Ctrl+C`.

Nếu lệnh `php` không được nhận diện trong VS Code, dùng đường dẫn PHP của Laragon:

```powershell
& 'C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe' scripts/init_db.php
& 'C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe' -S 127.0.0.1:8000 -t public public/router.php
```

Nếu dùng đường dẫn thư mục con của Apache Laragon thay vì built-in server, đặt `APP_BASE_PATH=/AI-Coding-Mentor-PHP/public` trong `.env` và bảo đảm Apache cho phép `mod_rewrite` và `.htaccess`. Cách đơn giản nhất để thử là dùng lệnh PHP built-in server ở trên.

## 3. Kiểm tra Gemini

Trong `.env`, cấu hình các biến:

```env
GEMINI_API_KEY=YOUR_KEY
GEMINI_MODEL=gemini-4-hydrogen
GEMINI_EMBEDDING_MODEL=gemini-embedding-001
GEMINI_CONNECT_TIMEOUT_SECONDS=15
GEMINI_TIMEOUT_SECONDS=90
GEMINI_EMBEDDING_TIMEOUT_SECONDS=8
```

Kiểm tra môi trường (không hiển thị API key) bằng:

```powershell
php scripts/check_environment.php
```

Kiểm tra độc lập kết nối Gemini bằng:

```powershell
php scripts/test_gemini.php
```

Nếu kiểm tra báo cURL timeout, vấn đề là đường truyền/DNS/tường lửa hoặc dịch vụ API, không phải testcase hay giao diện. Không gửi API key trong ảnh chụp hoặc file ZIP.

## 4. Bật Python Sandbox và testcase

Mặc định `SANDBOX_ENABLED=false` để tránh chạy mã người học trước khi Docker sẵn sàng.

1. Cài và mở Docker Desktop; chờ Docker báo đang chạy.
2. Tại thư mục gốc dự án, build image:

   ```powershell
   docker build -t aim-code-runner:latest sandbox
   ```

3. Kiểm tra image đã tồn tại:

   ```powershell
   docker image inspect aim-code-runner:latest
   ```

4. Sửa `.env`:

   ```env
   SANDBOX_ENABLED=true
   SANDBOX_IMAGE=aim-code-runner:latest
   SANDBOX_TIMEOUT=5
   SANDBOX_MEMORY=128m
   SANDBOX_CPUS=0.5
   SANDBOX_PIDS=32
   ```

5. Dừng PHP server bằng `Ctrl+C`, rồi chạy lại lệnh khởi chạy website.
6. Tạo phiên mới, chọn bài `Tính tổng số chẵn`, dán code Python, nhập input và bấm **Chạy thử** hoặc **Nộp bài**.

Runner không bind-mount thư mục dự án vào container. Container dùng `--network none`, root filesystem chỉ đọc, user không đặc quyền, giới hạn CPU/RAM/PID/thời gian/đầu ra và bị hủy sau mỗi lần chạy. Đây vẫn là sandbox demo học thuật, không phải dịch vụ chạy mã công khai đã được kiểm toán.

Nếu Docker chưa chạy, API sẽ trả trạng thái `docker_error`; nếu sandbox đang tắt, testcase sẽ trả `sandbox_disabled` thay vì báo sai bài. Test ẩn không được trả nội dung input/expected cho trình duyệt.

## 5. Database

SQLite được tạo tự động tại `storage/database.sqlite`. Chạy lại `php scripts/init_db.php` để tạo bảng và chèn dữ liệu mẫu nếu chưa có. Không xóa file database nếu muốn giữ lịch sử phiên.

## 6. API chính

- `GET /api/problems`
- `POST /api/sessions`
- `POST /api/sessions/{id}/messages`
- `POST /api/sessions/{id}/run`
- `POST /api/sessions/{id}/submit`
- `GET /api/sessions/{id}/log`
- `POST /api/admin/docs`
- `POST /api/admin/eval`

## 7. Giới hạn hiện tại

Đây là bản nền tảng để phát triển tiếp. Luồng agent hiện gọi Gemini một lần cho mỗi tin nhắn; chưa phải vòng lặp gọi công cụ tự động nhiều bước. Endpoint đánh giá C0/C1/C2 hiện mới ghi nhận khung kịch bản, chưa tạo báo cáo đo chất lượng tự động hoàn chỉnh. Cần hoàn thiện các phần này trước khi xem là đáp ứng đầy đủ đặc tả Harness.

## Tự động nâng/hạ mức gợi ý (LevelAdvisor)

Trước đây mức gợi ý chỉ tăng khi người học nộp bài sai hoặc bấm nút xin gợi ý, nên chat nhiều lượt vẫn quanh quẩn ở một mức.
Từ bản này, sau **mỗi lượt chat** harness tự đánh giá (`src/LevelAdvisor.php`, luật cố định, không dùng LLM) rồi nâng hoặc hạ 1 mức:

| Tín hiệu | Tác động |
|---|---|
| Kết quả chạy thử mã không cải thiện so với lượt trước | +1 điểm kẹt |
| Mã không đổi so với lượt trước mà vẫn chưa đúng | +1 điểm kẹt |
| Người học nói "em bí / không hiểu / vẫn sai..." | +2 điểm kẹt |
| Đã hỏi từ 4 lượt ở cùng mức mà chưa tiến triển | +1 điểm kẹt mỗi lượt |
| Kết quả chạy mã tốt hơn lượt trước (lỗi cú pháp < lỗi chạy < sai đáp án < đạt) | +1 điểm tiến bộ, xóa điểm kẹt |
| Mã đạt các ví dụ công khai | +2 điểm tiến bộ |
| Người học nói "em hiểu rồi / để em tự làm..." | +1 điểm tiến bộ |

- Điểm kẹt >= 3 và đã hỏi >= 2 lượt ở mức này -> **nâng 1 mức** (tối đa L3).
- Điểm tiến bộ liên tiếp >= 2 -> **hạ 1 mức** (tối thiểu L0; từ L4 được hạ về L3).
- Mỗi lần đổi mức, điểm về 0 và lượt kế tiếp không bị phạt "mã chưa đổi" (cooldown).
- L4 vẫn chỉ mở khi giảng viên cho phép bài tập và người học yêu cầu rõ; tin nhắn dụ bỏ qua luật (R7) không bao giờ giúp nâng mức.
- Mọi lượt đánh giá được ghi vào bảng `level_events` (xem qua `GET /api/sessions/{id}/log`), dùng làm số liệu cho báo cáo.
- Chỉnh ngưỡng trong `.env`: `LEVEL_AUTO_ENABLED`, `LEVEL_UP_THRESHOLD`, `LEVEL_MIN_TURNS`, `LEVEL_LONG_TURNS`, `LEVEL_DOWN_STREAK`.
- Kiểm thử: `php scripts/test_level_advisor.php`.
