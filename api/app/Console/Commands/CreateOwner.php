<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateOwner extends Command
{
    protected $signature = 'bengkel:buat-pemilik {organisasi : Nama bengkel} {email}';

    protected $description = 'Membuat organisasi (bengkel) beserta akun Pemilik pertamanya';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (User::where('email', $email)->exists()) {
            $this->error('Email sudah dipakai.');

            return self::FAILURE;
        }
        $password = (string) $this->secret('Kata sandi (minimal 10 karakter)');
        if (strlen($password) < 10) {
            $this->error('Kata sandi terlalu pendek.');

            return self::FAILURE;
        }

        $name = (string) $this->argument('organisasi');
        $org = Organization::create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4))]);
        $owner = new User(['name' => 'Pemilik '.$name, 'email' => $email, 'password' => $password]);
        $owner->organization_id = $org->id;
        $owner->role = Role::Owner;
        $owner->save();

        $this->info("Organisasi dibuat. Kode bengkel: {$org->slug}");

        return self::SUCCESS;
    }
}
