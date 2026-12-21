<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class RecoveryController
{
    private function destination(Request $request): string
    {
        $portal = $request->input('portal');
        if (in_array($portal, ['creator', 'admin'], true)) {
            return "/$portal/login";
        }
        $play = $request->input('play');

        return is_string($play) && preg_match('~^[1-9][0-9]{0,14}/[1-9][0-9]{0,3}$~D', $play)
            ? '/login?'.http_build_query(['play' => $play]) : '/login';
    }

    public function form(Request $request, ?string $token = null)
    {
        return response()->view('recovery', [
            'token' => $token,
            'back' => $this->destination($request),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function send(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email|max:254']);
        $origin = rtrim(config('app.url'), '/');
        if (! app()->environment('testing') && (in_array(config('mail.default'), ['array', 'log'], true) || ! str_starts_with($origin, 'https://'))) {
            return back()->withErrors(['email' => 'Email recovery is currently unavailable. Contact the platform administrator.']);
        }
        $context = $request->only('portal', 'play');
        ResetPassword::createUrlUsing(fn (User $user, string $token) => $origin.'/reset-password/'.$token.'?'.http_build_query([
            'email' => $user->getEmailForPasswordReset(),
        ] + $context));
        try {
            Password::sendResetLink($credentials);
        } catch (TransportExceptionInterface) {
            logger()->error('Password reset transport failed.');
        } finally {
            ResetPassword::$createUrlCallback = null;
        }

        return back()->with('status', 'If an account matches, check your inbox and spam folder for a reset link. It expires in 60 minutes.');
    }

    public function reset(Request $request)
    {
        $credentials = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email|max:254',
            'password' => 'required|string|min:12|max:72|confirmed',
        ]);
        $status = Password::reset($credentials, function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'This link is invalid or expired. Request another link.']);
        }

        return redirect($this->destination($request))->with('status', 'Password updated. Sign in with your new password.');
    }
}
