<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ ucfirst($portal) }} · NeNe’s Little Big Dramas</title><link rel="stylesheet" href="/style.css?v=studio1"></head>
<body class="auth"><img class="scene" src="/art/login.webp" alt="">
<form method="post" action="{{ request()->getPathInfo() }}" class="stack">
@csrf
<b class="brand"><span class="mark"></span>NeNe’s Little Big Dramas</b>
@if($portal==='setup')
<h1>Activate admin</h1>
<p>Grant full admin access to <strong>{{ auth()->user()->email }}</strong>. Only continue if this is your account.</p>
<label>One-time setup code<input name="current_password" required autocomplete="off" type="password"></label>
@else
<h1>{{ $portal==='admin'?'Admin sign-in':'Creator sign-in' }}</h1>
<p>{{ $portal==='admin'?'Review releases and manage creator access.':'Manage your series, upload episodes and submit for review.' }}</p>
<label>Email<input name="email" value="{{ old('email') }}" type="email" required autocomplete="email"></label>
@endif
<label>{{ $portal==='setup'?'Confirm account password':'Password' }}<input type="password" required autocomplete="current-password" name="password"></label>
@if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
<button class="primary">{{ $portal==='setup'?'Activate admin':'Sign in' }}</button>
@if($portal==='creator')<small>Use the viewer account approved by your administrator.</small>@endif
<a class="switch" href="/">Back to viewing</a>
</form></body></html>
