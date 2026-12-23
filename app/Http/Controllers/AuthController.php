<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login', [
            'demoMode' => (bool) config('app.demo_mode', false),
        ]);
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function switchDemoRole(Request $request): RedirectResponse
    {
        if (! config('app.demo_mode', false)) {
            abort(403, 'Quick Demo Switcher hanya aktif saat APP_DEMO_MODE=true.');
        }

        $validated = $request->validate([
            'role' => ['required', 'in:owner,store_manager'],
        ]);

        $user = User::where('role', $validated['role'])->first();

        if (! $user) {
            return back()->with('error', 'Akun demo untuk peran tersebut belum tersedia. Jalankan seeder terlebih dahulu.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        $roleLabel = $user->isOwner() ? 'Owner' : 'Store Manager';

        return redirect()->route('dashboard')
            ->with('success', "Mode Demo aktif sebagai {$user->name} ({$roleLabel}).");
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'Anda telah keluar dari sesi BRISE-Agent BI.');
    }
}
