<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class AuthController extends Controller
{
    public function loginForm()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt($credentials, $request->has('remember'))) {
            $request->session()->regenerate();
            return redirect()->intended(route('dashboard'))->with('success', 'Selamat datang kembali!');
        }

        return back()->withErrors([
            'email' => 'Email atau password salah.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login')->with('success', 'Berhasil keluar dari sistem.');
    }

    public function forgotPasswordForm()
    {
        return view('auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $user = User::where('email', $request->email)->first();

        // Selalu respon sama untuk mencegah user enumeration.
        if ($user) {
            $token = Str::random(60);

            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $request->email],
                [
                    'token' => Hash::make($token),
                    'created_at' => now()
                ]
            );

            $resetUrl = route('password.reset', ['token' => $token, 'email' => $request->email]);

            // Jangan bocorkan token reset di response/session. URL hanya dicatat
            // pada mode debug (lokal) untuk keperluan demo; produksi tidak mencatatnya.
            if (config('app.debug')) {
                logger()->debug('Password reset link generated', ['url' => $resetUrl]);
            } else {
                logger()->info('Password reset link generated', ['email' => $request->email]);
            }
        }

        return back()->with('status', 'Jika email terdaftar, kami telah mengirimkan instruksi reset password.');
    }

    public function resetPasswordForm(Request $request, $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->email
        ]);
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|min:6|confirmed',
        ]);

        $tokenRow = DB::table('password_reset_tokens')->where('email', $request->email)->first();

        $expireMinutes = (int) config('auth.passwords.users.expire', 60);

        if (!$tokenRow || !Hash::check($request->token, $tokenRow->token) || Carbon::parse($tokenRow->created_at)->addMinutes($expireMinutes)->isPast()) {
            return back()->withErrors(['email' => 'Token reset password tidak valid atau sudah kadaluarsa.']);
        }

        $user = User::where('email', $request->email)->first();
        if ($user) {
            $user->password = Hash::make($request->password);
            $user->save();

            DB::table('password_reset_tokens')->where('email', $request->email)->delete();

            return redirect()->route('login')->with('success', 'Password Anda berhasil diperbarui. Silakan login.');
        }

        return back()->withErrors(['email' => 'Terjadi kesalahan. Silakan coba lagi.']);
    }
}
