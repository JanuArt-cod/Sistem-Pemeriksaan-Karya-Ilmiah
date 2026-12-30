<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Membuat satu akun admin/pembimbing dari variabel environment.
     * Jalankan saat setup sebelum config:cache diaktifkan.
     */
    public function run(): void
    {
        $name = trim((string) env('ADMIN_NAME', ''));
        $email = strtolower(trim((string) env('ADMIN_EMAIL', '')));
        $password = (string) env('ADMIN_PASSWORD', '');

        if ($name === '' || $email === '' || $password === '') {
            throw new RuntimeException(
                'ADMIN_NAME, ADMIN_EMAIL, dan ADMIN_PASSWORD wajib diisi di file .env sebelum menjalankan AdminUserSeeder.'
            );
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Format ADMIN_EMAIL pada .env tidak valid.');
        }

        if (mb_strlen($password) < 12 || str_starts_with(strtolower($password), 'ganti-dengan-')) {
            throw new RuntimeException(
                'ADMIN_PASSWORD minimal 12 karakter dan tidak boleh memakai nilai contoh.'
            );
        }

        if (User::query()->where('email', '!=', $email)->exists()) {
            throw new RuntimeException(
                'Akun admin lain sudah terdaftar. MVP SIRAPI hanya menggunakan satu akun admin/pembimbing.'
            );
        }

        $admin = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'email_verified_at' => now(),
            ]
        );

        if ($admin->wasRecentlyCreated) {
            $this->command?->info('Akun admin/pembimbing berhasil dibuat.');
        } else {
            $this->command?->warn('Akun admin/pembimbing dengan email tersebut sudah ada; tidak diubah.');
        }
    }
}