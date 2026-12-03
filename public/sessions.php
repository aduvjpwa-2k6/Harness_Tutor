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
    <title>Chọn phiên học</title>
    <link rel="stylesheet" href="site.css">
    <link rel="icon" type="image/svg+xml" href="assets/harness-ai-favicon.svg" />
</head>

<body class="sessions-page">
    <div class="card">
        <div class="card-head">
            <h1>Chọn phiên học</h1>
            <a class="link-quiet" href="<?= htmlspecialchars($basePath) ?>/index.php">← Trang chủ</a>
        </div>

        <div class="new-box">
            <label for="title">Nội dung phiên mới</label>
            <textarea id="title" rows="4"></textarea>
            <div class="right"><button class="btn-primary" id="create">⊕ Tạo phiên mới</button></div>
        </div>

        <h2>MỞ PHIÊN CŨ</h2>
        <div id="list" class="list"></div>
    </div>
    <script>
        window.APP_BASE_PATH = <?= json_encode($basePath, JSON_UNESCAPED_SLASHES) ?>;
    </script>
    <script src="common.js"></script>
    <script src="sessions.js"></script>
</body>

</html>