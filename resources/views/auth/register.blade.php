@extends('layouts.portal')

@section('title', 'Daftar Akun Pelanggan')

@section('content')
<section class="max-w-7xl mx-auto px-5 sm:px-8 py-12 sm:py-16 flex items-center justify-center">
    <div class="w-full max-w-md space-y-6">
        <div class="text-center space-y-2">
            <p class="font-mono text-[11px] tracking-[0.14em] uppercase text-burgundy">Registrasi User Umum</p>
            <h1 class="font-serif text-3xl sm:text-4xl font-semibold tracking-[-0.02em] text-ink leading-tight">
                Buat Akun <span class="italic text-burgundy">BRISE.</span>
            </h1>
            <p class="text-sm text-muted-mono leading-relaxed">
                Simpan riwayat booking ruangan, tiket kerja sama acara, dan referensi menu favorit Anda.
            </p>
        </div>

        <div class="bg-ivory rounded-2xl border border-[#241A15]/10 shadow-xs p-6 sm:p-7 space-y-5">
            <form method="POST" action="{{ route('register.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="name" class="block text-xs font-semibold text-ink mb-1.5">Nama Lengkap</label>
                    <input id="name"
                           name="name"
                           type="text"
                           value="{{ old('name') }}"
                           required
                           autofocus
                           placeholder="Nama lengkap Anda"
                           class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    @error('name')
                        <p class="mt-1 text-xs font-medium text-[#9F1239]">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="email" class="block text-xs font-semibold text-ink mb-1.5">Alamat Email</label>
                    <input id="email"
                           name="email"
                           type="email"
                           value="{{ old('email') }}"
                           required
                           autocomplete="email"
                           placeholder="email@contoh.id"
                           class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    @error('email')
                        <p class="mt-1 text-xs font-medium text-[#9F1239]">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="phone" class="block text-xs font-semibold text-ink mb-1.5">Nomor WhatsApp (Opsional)</label>
                    <input id="phone"
                           name="phone"
                           type="text"
                           value="{{ old('phone') }}"
                           placeholder="08xxxxxxxxxx"
                           class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    @error('phone')
                        <p class="mt-1 text-xs font-medium text-[#9F1239]">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-xs font-semibold text-ink mb-1.5">Kata Sandi (Min. 8 karakter)</label>
                    <input id="password"
                           name="password"
                           type="password"
                           required
                           autocomplete="new-password"
                           placeholder="Minimal 8 karakter"
                           class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                    @error('password')
                        <p class="mt-1 text-xs font-medium text-[#9F1239]">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="block text-xs font-semibold text-ink mb-1.5">Ulangi Kata Sandi</label>
                    <input id="password_confirmation"
                           name="password_confirmation"
                           type="password"
                           required
                           autocomplete="new-password"
                           placeholder="Ketik ulang kata sandi"
                           class="w-full min-h-11 rounded-xl bg-white border border-[#241A15]/18 px-3.5 py-2.5 text-sm text-ink placeholder:text-muted-mono/65 focus:border-burgundy">
                </div>

                <button type="submit"
                        class="w-full min-h-11 rounded-xl bg-burgundy hover:bg-burgundy-dark text-[#FAF7F1] font-semibold py-2.5 px-4 text-sm transition-colors">
                    Buat Akun Pelanggan
                </button>
            </form>

            @if ($googleOAuthEnabled)
                <div class="pt-4 border-t border-[#241A15]/10">
                    <a href="{{ route('auth.google') }}"
                       class="w-full min-h-11 inline-flex items-center justify-center gap-2.5 rounded-xl bg-[#FAF7F1] hover:bg-sand border border-[#241A15]/20 text-ink text-sm font-medium transition-colors">
                        <span>Daftar dengan Google</span>
                    </a>
                </div>
            @endif

            <div class="pt-4 border-t border-[#241A15]/10 text-center text-xs text-muted-mono">
                Sudah memiliki akun?
                <a href="{{ route('login') }}" class="font-semibold text-burgundy hover:underline ml-1">
                    Masuk di sini
                </a>
            </div>
        </div>
    </div>
</section>
@endsection
