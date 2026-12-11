<?php
/** View: halaman status API (GET /). */
$esc = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $esc($appName) ?> — Status</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0f172a; color: #e2e8f0;
               font: 15px/1.6 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
        .card { width: min(560px, 92vw); padding: 32px; border-radius: 20px; background: #1e293b;
                box-shadow: 0 24px 60px rgba(0,0,0,.35); border: 1px solid #334155; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        .ok { color: #34d399; font-weight: 700; }
        .meta { color: #94a3b8; margin: 0 0 20px; }
        code { background: #0f172a; padding: 2px 6px; border-radius: 6px; color: #93c5fd; }
        ul { columns: 2; padding-left: 18px; margin: 8px 0 0; }
        li { margin: 3px 0; break-inside: avoid; }
        .hint { margin-top: 20px; color: #94a3b8; font-size: 13px; }
    </style>
</head>
<body>
    <main class="card">
        <h1><?= $esc($appName) ?></h1>
        <p class="meta">Status: <span class="ok">AKTIF</span> &nbsp;•&nbsp; Driver DB: <code><?= $esc($driver) ?></code></p>
        <p style="margin:0">Action yang sudah berjalan di MVC:</p>
        <ul>
            <?php foreach ($actions as $action): ?>
                <li><code><?= $esc($action) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <p class="hint">Gunakan <code>POST</code> dengan body <code>{ "action": "...", "token": "...", "payload": {} }</code>.</p>
    </main>
</body>
</html>
