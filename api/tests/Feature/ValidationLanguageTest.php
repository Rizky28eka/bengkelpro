<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ValidationLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_pesan_validasi_berbahasa_indonesia_bukan_kunci_mentah(): void
    {
        config(['app.locale' => 'id']);
        app()->setLocale('id');

        $errors = $this->postJson('/api/v1/auth/login', [])->assertStatus(422)->json('errors');
        $this->assertSame('Email wajib diisi.', $errors['email'][0]);
        $this->assertSame('Kata sandi wajib diisi.', $errors['password'][0]);

        $errors = $this->postJson('/api/v1/auth/register', ['email' => 'x', 'password' => 'a', 'password_confirmation' => 'b', 'name' => str_repeat('a', 200)])->json('errors');
        foreach (array_merge(...array_values($errors)) as $message) {
            $this->assertStringNotContainsString('validation.', $message);
        }
    }
}
