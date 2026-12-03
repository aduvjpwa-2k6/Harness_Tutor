<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
$basePath = rtrim((string) cfg('APP_BASE_PATH', ''), '/');
?>
<!doctype html>
<html lang="vi">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>AI Coding Mentor</title>
    <link rel="stylesheet" href="style.css">
    <link rel="icon" type="image/svg+xml" href="assets/harness-ai-favicon.svg" />
</head>

<body>
    <header>
        <div class="brand">AI Coding Mentor</div><span>Gia sư AI · Trợ lý lập trình</span>
        <a class="back" href="<?= htmlspecialchars($basePath) ?>/index.php">← Trang chủ</a>
    </header>
    <main>
        <section class="toolbar">
            <strong id="sessTitle"></strong>
            <label>Chế độ <select id="mode">
                    <option value="tutor">Gia sư AI</option>
                    <option value="coding">Trợ lý lập trình</option>
                </select></label>
            <label>Bài tập <select id="problem">
                    <option value="">Không chọn bài tập</option>
                </select></label>
            <span id="status">Chưa bắt đầu</span>
        </section>
        <section class="layout">
            <aside class="panel">
                <h2>Đề bài</h2>
                <div id="statement">Chọn bài tập để xem nội dung.</div>
                <h3>Trạng thái</h3>
                <div id="levelBox">
                    <p>Mức gợi ý: <b id="level">L0</b></p>
                    <p><small id="levelDesc"></small></p>
                </div>
                <p>Kết quả: <b id="score">Chưa chấm</b></p>
            </aside>

            <section class="panel editor">
                <h2>Trình soạn mã Python</h2>
                <div class="code-editor">
                    <pre id="gutter" class="gutter" aria-hidden="true">1</pre>
                    <div class="code-wrap">
                        <pre id="hl" class="hl" aria-hidden="true"></pre>
                        <textarea id="code" spellcheck="false" wrap="off" autocomplete="off" autocapitalize="off" placeholder="# Viết mã Python tại đây"></textarea>
                    </div>
                </div>
                <label>Input <textarea id="stdin" class="stdin" placeholder="Dữ liệu đầu vào"></textarea></label>
                <div class="actions"><button id="run">Chạy thử</button><button id="submit">Nộp bài</button></div>
                <h3>Kết quả chạy</h3>
                <pre id="output">Chưa chạy chương trình.</pre>
                <div id="grade" hidden></div>
            </section>

            <section class="panel chat">
                <div class="resize-handle resize-left" data-dir="left"></div>
                <div class="resize-handle resize-bottom" data-dir="bottom"></div>
                <div class="resize-handle resize-corner" data-dir="corner"></div>
                <h2>Trò chuyện với AI</h2>
                <div id="messages"></div>
                <div id="suggest" class="suggest" aria-label="Câu hỏi gợi ý"></div>
                <div class="composer"><textarea id="message" placeholder="Nhập tin nhắn..."></textarea><button id="send" type="button" aria-label="Gửi" title="Gửi"><svg width="22" height="22" viewBox="0 0 24 24" fill="#fff" aria-hidden="true"><path d="M2.5 11.2 20.6 3.4c.9-.4 1.8.5 1.4 1.4l-7.8 18.1c-.4.9-1.7.9-2 0l-2.3-7.1-7.1-2.3c-.9-.3-.9-1.6-.3-2.3zm7.4 2.4 1.6 4.9 5.1-11.8-11.8 5.1 4.4 1.4 3.5-3.5-2.8 3.9z"/></svg></button></div>
                <button id="escalate" type="button" title="Xin gợi ý chi tiết hơn một mức">Em bế tắc, xin gợi ý thêm</button>
                <small id="citations"></small>
            </section>
        </section>
    </main>
    <script>
        window.APP_BASE_PATH = <?= json_encode($basePath, JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="common.js"></script>
    <script src="editor.js"></script>
    <script src="app.js"></script>
</body>

</html>