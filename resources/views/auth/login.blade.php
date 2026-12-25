@extends('layouts.portal')

@section('title', 'Masuk ke BRISE')

@section('content')
<section class="max-w-7xl mx-auto px-5 sm:px-8 py-12 sm:py-16 flex items-center justify-center">
    <div class="w-full max-w-md space-y-6">
        <div class="text-center space-y-2">
            <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Autentikasi Akun</p>
            <h1 class="font-serif text-3xl sm:text-4xl font-semibold tracking-[-0.02em] text-ink leading-tight">
                Masuk ke <span class="italic text-burgundy">BRISE.</span>
            </h1>
            <p class="text-sm text-muted-mono leading-relaxed">
                Gunakan akun pelanggan, Manager, atau Pemilik BRISE Coffee &amp; Eatery Jember.
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs p-6 sm:p-7 space-y-5">
            <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="email" class="block text-xs font-semibold text-ink mb-1.5">Alamat Email</label>
                    <input id="email"
                           name="email"
                           type="email"
                           value="{{ old('email') }}"
                           required
                           autofocus
                           autocomplete="email"
                           placeholder="nama@email.com"
                           class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    @error('email')
                        <p class="mt-1 text-xs font-medium text-[#9F1239]">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-ink mb-1.5">Kata Sandi</label>
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           autocomplete="current-password"
                           placeholder="Masukkan kata sandi"
                           class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    @error('password')
                        <p class="mt-1 text-xs font-medium text-[#9F1239]">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-between text-xs text-muted-mono">
                    <label for="remember" class="inline-flex items-center gap-2 min-h-11">
                        <input id="remember" type="checkbox" name="remember" class="w-4 h-4 rounded border-[#241A15]/25 accent-[#6B1D23]">
                        <span>Pertahankan sesi masuk</span>
                    </label>
                </div>

                <button type="submit"
                        class="w-full min-h-11 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] font-semibold py-2.5 px-4 text-sm transition-colors">
                    Masuk ke Akun
                </button>
            </form>

            @if ($googleOAuthEnabled)
                <div class="pt-4 border-t border-[#241A15]/10 space-y-3">
                    <a href="{{ route('auth.google') }}"
                       class="w-full min-h-11 inline-flex items-center justify-center gap-2.5 rounded-xl bg-[#FAF7F1] hover:bg-sand border border-[#241A15]/20 text-ink text-sm font-medium transition-colors">
                        <span>Lanjutkan dengan Google</span>
                    </a>
                </div>
            @endif

            <div class="pt-4 border-t border-[#241A15]/10 text-center text-xs text-muted-mono">
                Belum memiliki akun pelanggan?
                <a href="{{ route('register') }}" class="font-semibold text-burgundy hover:underline ml-1">
                    Daftar Akun Baru
                </a>
            </div>
        </div>
    </div>
</section>
@endsection
