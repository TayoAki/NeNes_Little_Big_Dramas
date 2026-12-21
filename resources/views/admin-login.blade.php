<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<link rel="icon" type="image/webp" href="/brand/bonita.webp"><title>Admin sign-in · Bonita</title>
<link rel="stylesheet" href="/style.css?v=studio1">
<link rel="stylesheet" href="/workspace-login.css?v=1">
</head>
<body class="auth admin-entry">
<main>
    <a class="brand" href="/"><img src="/brand/bonita.webp" alt="Bonita" style="width:125px;height:auto"></a>
    <div class="workspace-label">
        <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 2 3.5 5v6c0 5 3.5 9 8.5 11 5-2 8.5-6 8.5-11V5Z"/><path d="m8 12 3 3 5-6"/></svg>
        Admin console
    </div>
    <h1>Admin sign-in</h1>
    <p>Use your administrator account to review releases and manage creator access.</p>
    <form method="post" action="/admin/login" class="stack">
        @include('workspace-credentials', ['button' => 'Open admin console'])
    </form>
    <a class="switch" href="/">Back to watching</a>
</main>
</body>
</html>
