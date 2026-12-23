<?php

namespace Database\Seeders;

use App\Models\CafeTable;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserAndTableSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'owner@brise.id'],
            [
                'name' => 'Raka Pratama (Owner)',
                'role' => User::ROLE_OWNER,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'manager@brise.id'],
            [
                'name' => 'Nadia Kusuma (Store Manager)',
                'role' => User::ROLE_STORE_MANAGER,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]
        );

        $tables = [
            ['code' => 'IN-01', 'name' => 'Indoor 01 - Dekat Bar', 'capacity' => 2, 'area' => 'indoor', 'status' => 'available', 'notes' => 'Cocok untuk solo/duo WFC, dekat colokan listrik.'],
            ['code' => 'IN-02', 'name' => 'Indoor 02 - Sudut Jendela', 'capacity' => 2, 'area' => 'indoor', 'status' => 'occupied', 'notes' => 'Pencahayaan alami menghadap Jalan Kalimantan.'],
            ['code' => 'IN-03', 'name' => 'Indoor 03 - Meja Tengah', 'capacity' => 4, 'area' => 'indoor', 'status' => 'available', 'notes' => 'Area AC utama.'],
            ['code' => 'IN-04', 'name' => 'Indoor 04 - Sofa Lounge', 'capacity' => 4, 'area' => 'indoor', 'status' => 'reserved', 'notes' => 'Sofa nyaman untuk diskusi santai.'],
            ['code' => 'OUT-01', 'name' => 'Outdoor 01 - Teras Depan', 'capacity' => 4, 'area' => 'outdoor', 'status' => 'available', 'notes' => 'Area merokok / semi-terbuka.'],
            ['code' => 'OUT-02', 'name' => 'Outdoor 02 - Taman Belakang', 'capacity' => 6, 'area' => 'outdoor', 'status' => 'available', 'notes' => 'Teduh di bawah kanopi, cocok untuk grup sore.'],
            ['code' => 'OUT-03', 'name' => 'Outdoor 03 - Patio Panjang', 'capacity' => 6, 'area' => 'outdoor', 'status' => 'available', 'notes' => 'Bisa digabung untuk acara komunitas.'],
            ['code' => 'MC-01', 'name' => 'Meeting Corner A', 'capacity' => 10, 'area' => 'meeting_corner', 'status' => 'available', 'notes' => 'Dilengkapi TV presentasi & papan tulis.'],
            ['code' => 'MC-02', 'name' => 'Meeting Corner VIP', 'capacity' => 16, 'area' => 'meeting_corner', 'status' => 'available', 'notes' => 'Ruang privat berpartisi kaca untuk workshop/event kecil.'],
        ];

        foreach ($tables as $table) {
            CafeTable::updateOrCreate(['code' => $table['code']], $table);
        }
    }
}
