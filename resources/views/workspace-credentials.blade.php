@csrf
@if(session('status'))<p role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
<label>Email address<input name="email" value="{{ old('email') }}" type="email" required autocomplete="username" autocapitalize="none" maxlength="254"></label>
<label>Password<input name="password" type="password" required autocomplete="current-password" maxlength="72"></label>
<button type="submit" class="primary">{{ $button }}</button>
<a class="switch" href="/forgot-password?portal={{ request()->segment(1) }}">Forgot password?</a>
