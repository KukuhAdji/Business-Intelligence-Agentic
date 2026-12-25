<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class BootstrapProductionCommand extends Command
{
    protected $signature = 'brise:bootstrap-production
        {--owner-email=owner@brise-jember.id : Email akun Pemilik}
        {--owner-name=Pemilik BRISE Jember : Nama akun Pemilik}
        {--owner-password= : Kata sandi Pemilik (default dari BRISE_OWNER_PASSWORD atau acak)}
        {--manager-email=manager@brise-jember.id : Email akun Manager}
        {--manager-name=Manager Operasional BRISE : Nama akun Manager}
        {--manager-password= : Kata sandi Manager (default dari BRISE_MANAGER_PASSWORD atau acak)}';

    protected $description = 'Inisialisasi akun Pemilik dan Manager produksi BRISE dengan kata sandi kuat terenkripsi.';

    public function handle(): int
    {
        $ownerPassword = (string) ($this->option('owner-password') ?: env('BRISE_OWNER_PASSWORD', ''));
        $ownerGenerated = false;
        if ($ownerPassword === '') {
            $ownerPassword = Str::password(16);
            $ownerGenerated = true;
        }

        $managerPassword = (string) ($this->option('manager-password') ?: env('BRISE_MANAGER_PASSWORD', ''));
        $managerGenerated = false;
        if ($managerPassword === '') {
            $managerPassword = Str::password(16);
            $managerGenerated = true;
        }

        $owner = User::updateOrCreate(
            ['email' => (string) $this->option('owner-email')],
            [
                'name' => (string) $this->option('owner-name'),
                'role' => User::ROLE_OWNER,
                'password' => Hash::make($ownerPassword),
                'must_change_password' => $ownerGenerated,
                'email_verified_at' => now(),
            ]
        );

        $manager = User::updateOrCreate(
            ['email' => (string) $this->option('manager-email')],
            [
                'name' => (string) $this->option('manager-name'),
                'role' => User::ROLE_MANAGER,
                'password' => Hash::make($managerPassword),
                'must_change_password' => $managerGenerated,
                'email_verified_at' => now(),
            ]
        );

        $this->info('Bootstrap akun produksi BRISE-Agent BI selesai.');
        $this->table(
            ['Peran', 'Nama', 'Email', 'Wajib Ganti Sandi'],
            [
                ['Pemilik (owner)', $owner->name, $owner->email, $owner->must_change_password ? 'Ya' : 'Tidak'],
                ['Manager (manager)', $manager->name, $manager->email, $manager->must_change_password ? 'Ya' : 'Tidak'],
            ]
        );

        if ($ownerGenerated) {
            $this->warn("Kata sandi sementara Pemilik (simpan segera): {$ownerPassword}");
        }
        if ($managerGenerated) {
            $this->warn("Kata sandi sementara Manager (simpan segera): {$managerPassword}");
        }

        return self::SUCCESS;
    }
}
