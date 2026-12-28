<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="icon" type="image/webp" href="/brand/bonita.webp"><title>Bonita</title><link rel="stylesheet" href="/style.css?v=art1">
</head>
<body class="auth"><img class="scene" src="/art/login.webp" alt="" fetchpriority="high"><form method="post" action="/login" class="stack">
@csrf
@php
    $play = request()->query('play');
    $play = is_string($play) && preg_match('~^[1-9][0-9]{0,14}/[1-9][0-9]{0,3}$~D', $play) ? $play : null;
    $params = $play ? ['play' => $play] : [];
@endphp
@if($play)<input type="hidden" name="play" value="{{ $play }}">@endif
<b class="brand"><img src="/brand/bonita.webp" alt="Bonita" style="width:125px;height:auto"></b>
<h1>{{ request()->boolean('join') ? 'Create your account' : 'Welcome back' }}</h1>
@if(config("viewer.early_access"))
@if($play)<p>Return to episode {{ explode('/', $play)[1] }} after sign-in to see availability.</p>@endif
<p>Bonita is coming soon. <a href="/#early-access">Reserve {{ config("viewer.launch_bonus") }} free launch coins with just your email.</a></p>
@else
@if($play)
<p>Return to episode {{ explode('/', $play)[1] }} to confirm your unlock. New accounts get 30 test coins. No real charges.</p>
@else
<p>Watch free episodes without an account. New accounts get 30 test coins.</p>
@endif
@endif
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
<label>Email<input required type="email" name="email" autocomplete="email" value="{{ old('email') }}"></label>
<label>Password<input required type="password" name="password" autocomplete="{{ request()->boolean('join')?'new-password':'current-password' }}"></label>
@if(request()->boolean('join'))
<input type="hidden" name="register" value="1">
<label>Confirm password<input required type="password" name="password_confirmation" autocomplete="new-password"></label>
<small>Use at least 12 characters.</small>
@endif
<label style="display:flex;align-items:center;gap:10px">
<input style="width:18px;height:18px;flex:none;margin:0" type="checkbox" name="import_guest" value="1" @checked(old('import_guest'))>
Keep guest watch history, likes and saves on this device
</label>
@if(request()->boolean('join'))
<button class="primary">Create account</button><p class="switch">Already registered? <a href="{{ url('/login').($play ? '?'.http_build_query($params) : '') }}">Sign in</a></p>
@else
<a href="/forgot-password{{ $params ? '?'.http_build_query($params) : '' }}">Forgot password?</a>
<button class="primary">Sign in</button><p class="switch">New here? <a href="/login?{{ http_build_query(['join' => 1] + $params) }}">Create an account</a></p>
@endif
<a style="text-align:center" href="/">Keep browsing for free</a>
</form></body></html>
