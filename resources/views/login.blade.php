<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>NeNe’s Little Big Dramas</title><link rel="stylesheet" href="/style.css?v=art1">
</head>
<body class="auth"><img class="scene" src="/art/login.webp" alt="" fetchpriority="high"><form method="post" action="/login" class="stack">
@csrf
<b class="brand"><span class="mark"></span>NeNe’s Little Big Dramas</b>
<h1>{{ request()->boolean('join') ? 'Create your account' : 'Welcome back' }}</h1>
<p>Watch the first episode free. New viewers get 30 test coins. No real charges.</p>
@if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
<label>Email<input required type="email" name="email" autocomplete="email" value="{{ old('email') }}"></label>
<label>Password<input required type="password" name="password" autocomplete="{{ request()->boolean('join')?'new-password':'current-password' }}"></label>
@if(request()->boolean('join'))
<input type="hidden" name="register" value="1">
<label>Confirm password<input required type="password" name="password_confirmation" autocomplete="new-password"></label>
<small>Use at least 12 characters.</small>
<button class="primary">Create account</button><p class="switch">Already registered? <a href="/login">Sign in</a></p>
@else
<button class="primary">Sign in</button><p class="switch">New here? <a href="/login?join=1">Create an account</a></p>
@endif
<small style="text-align:center"><a href="/creator/login">Creator sign-in</a> &nbsp; · &nbsp; <a href="/admin/login">Admin sign-in</a></small>
</form></body></html>
