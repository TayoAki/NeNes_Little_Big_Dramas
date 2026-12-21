<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" type="image/webp" href="/brand/bonita.webp"><title>Creator sign-in · Bonita</title>
<link rel="stylesheet" href="/style.css?v=studio1">
<link rel="stylesheet" href="/workspace-login.css?v=1">
</head>
<body class="auth studio-entry">
<img class="scene" src="/brand/wedding.webp" alt="" fetchpriority="high">
<main>
    <a class="brand" href="/"><img src="/brand/bonita.webp" alt="Bonita" style="width:125px;height:auto"></a>
    <div class="workspace-label">Creator Studio</div>
    <h1>Creator sign-in</h1>
    <p>Upload episodes, manage your series and track reviews.</p>
    <form method="post" action="/creator/login" class="stack">
        @include('workspace-credentials', ['button' => 'Open Creator Studio'])
    </form>
    <small>Use the account approved for creator access.</small>
    <a class="switch" href="/">Back to watching</a>
</main>
</body>
</html>
