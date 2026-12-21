<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" type="image/webp" href="/brand/bonita.webp"><title>Activate admin · Bonita</title><link rel="stylesheet" href="/style.css?v=studio1"></head>
<body class="auth"><img class="scene" src="/art/login.webp" alt="">
<form method="post" action="/admin/setup" class="stack">
@csrf
<b class="brand"><img src="/brand/bonita.webp" alt="Bonita" style="width:125px;height:auto"></b>
<h1>Activate admin</h1>
<p>Grant full admin access to <strong>{{ auth()->user()->email }}</strong>. Only continue if this is your account.</p>
<label>One-time setup code<input name="current_password" required autocomplete="off" type="password"></label>
<label>Confirm account password<input type="password" required autocomplete="current-password" name="password"></label>
@if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
<button class="primary">Activate admin</button>
<a class="switch" href="/">Back to viewing</a>
</form></body></html>
