<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>NeNe’s Little Big Dramas</title><link rel="stylesheet" href="/style.css">
<style>body{background:linear-gradient(90deg,#08080bef,#08080b80),url('/samples/s1.webp') center/cover fixed;display:grid;place-items:center;min-height:100dvh;padding:20px}form{width:min(400px,100%);background:#17171bf7;border:1px solid #ffffff21;padding:28px;border-radius:22px}input{display:block;width:100%;padding:13px;border-radius:9px;background:#28282f;color:white;margin-top:6px;border:1px solid #ffffff30}a{color:#ff7899}h1{font-size:28px}</style></head>
<body><form method="post" action="/login" class="stack">
@csrf
<b style="color:#ff7899">NeNe’s Little Big Dramas</b>
<h1>{{ request()->boolean('join') ? 'Create your account' : 'Welcome back' }}</h1>
<p>Watch the first episode free. New viewers get 30 test coins. No real charges.</p>
@if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
<label>Email<input required type="email" name="email" autocomplete="email" value="{{ old('email') }}"></label>
<label>Password<input required type="password" name="password" autocomplete="{{ request()->boolean('join')?'new-password':'current-password' }}"></label>
@if(request()->boolean('join'))
<input type="hidden" name="register" value="1">
<label>Confirm password<input required type="password" name="password_confirmation" autocomplete="new-password"></label>
<small>Use at least 12 characters.</small>
<button class="primary">Create account</button><a href="/login">Already registered? Sign in</a>
@else
<button class="primary">Sign in</button><a href="/login?join=1">Create an account</a>
@endif
<small>Trailer imagery © Blender Foundation · <a href="/samples/CREDITS.txt">Credits</a></small>
</form></body></html>
