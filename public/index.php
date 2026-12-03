<?php

declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';
Database::init();
$basePath = rtrim((string) cfg('APP_BASE_PATH', ''), '/');
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($basePath !== '' && str_starts_with($requestPath, $basePath)) {
  $requestPath = substr($requestPath, strlen($basePath)) ?: '/';
}
if (str_starts_with($requestPath, '/api/')) {
  @ini_set('max_execution_time', '120');
  @set_time_limit(120);
  (new Api())->dispatch();
}
?>
<!doctype html>
<html lang="vi">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Harness cho Gia Sư AI và Trợ lý AI</title>
  <link rel="stylesheet" href="site.css">
  <link rel="icon" type="image/svg+xml" href="assets/harness-ai-favicon.svg" />
</head>

<body class="landing">
  <div class="hero-bg"></div>
  <main class="hero">
    <svg class="logo" viewBox="0 0 64 64" width="72" height="72" role="img" aria-label="Harness">
      <defs>
        <linearGradient id="hgBg" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0" stop-color="#3b6df0" />
          <stop offset="1" stop-color="#7c3aed" />
        </linearGradient>
      </defs>
      <rect x="2" y="2" width="60" height="60" rx="16" fill="url(#hgBg)" />
      <rect x="2" y="2" width="60" height="60" rx="16" fill="none" stroke="#fff" stroke-opacity=".35" stroke-width="1.5" />

      <!-- Ngoặc code < > -->
      <g fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
        <path d="M20 20 L9 32 L20 44" />
        <path d="M44 20 L55 32 L44 44" />
      </g>

      <!-- Mạng nơ-ron (AI) -->
      <g stroke="#fff" stroke-opacity=".75" stroke-width="1.6" stroke-linecap="round">
        <line x1="32" y1="20" x2="25" y2="32" />
        <line x1="32" y1="20" x2="39" y2="32" />
        <line x1="25" y1="32" x2="39" y2="32" />
        <line x1="25" y1="32" x2="32" y2="44" />
        <line x1="39" y1="32" x2="32" y2="44" />
      </g>
      <circle cx="32" cy="20" r="3.8" fill="#67e8f9" />
      <circle cx="25" cy="32" r="3.2" fill="#fff" />
      <circle cx="39" cy="32" r="3.2" fill="#fff" />
      <circle cx="32" cy="44" r="3.8" fill="#f472b6" />
    </svg>
    <h1>Harness cho Gia Sư AI và Trợ lý AI</h1>
    <p>Gia Sư AI và Trợ lý AI học lập trình</p>
    <a class="btn-primary" href="<?= htmlspecialchars($basePath) ?>/sessions.php">Mở trình soạn</a>
  </main>
</body>

</html>