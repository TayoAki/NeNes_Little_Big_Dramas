<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reset password · Bonita</title><link rel="stylesheet" href="/style.css?v=art1"></head>
<body class="auth"><img class="scene" src="/art/login.webp" alt="">
<form class="stack" method="post" action="{{ $token ? '/reset-password' : '/forgot-password' }}">
@csrf
@foreach(['play','portal'] as $key)
@if(is_string(request($key)))<input type="hidden" name="{{ $key }}" value="{{ request($key) }}">@endif
@endforeach
<a class="brand" href="/"><img src="/brand/bonita.webp" style="width:125px;height:auto" alt="Bonita"></a>
<h1>{{ $token ? 'New password' : 'Reset password' }}</h1>
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
@if($token)
<input type="hidden" name="token" value="{{ $token }}">
<input type="hidden" name="email" value="{{ request()->string('email') }}">
<label>New password<input type="password" required name="password" minlength="12" maxlength="72" autocomplete="new-password"></label>
<small>Use at least 12 characters.</small>
<label>Confirm password<input type="password" required name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password"></label>
<button class="primary">Update password</button>
<a href="/forgot-password?{{ http_build_query(request()->only('portal','play')) }}">Request another link</a>
@else
<p>Enter the email you use for Bonita. We’ll send a link to reset your password.</p>
<label>Email<input type="email" autocomplete="email" required name="email" maxlength="254"></label>
<button class="primary">Send reset link</button>
@endif
<a href="{{ $back }}">Back to sign-in</a>
</form></body></html>
