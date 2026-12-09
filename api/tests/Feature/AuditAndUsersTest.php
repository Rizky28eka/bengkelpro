<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class AuditAndUsersTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private function asToken(User $u): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'password-uji-123'])->json('access_token');
    }

    private function as(User $u): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($this->asToken($u));
    }

    public function test_pemilik_membuat_pengguna_dan_tercatat_di_audit(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $res = $this->as($owner)->postJson('/api/v1/users', [
            'name' => 'Andi', 'email' => 'andi@example.test', 'password' => 'sandi-awal-12345', 'role' => 'mechanic',
        ])->assertCreated();

        $log = AuditLog::where('action', 'user.created')->firstOrFail();
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame($owner->organization_id, $log->organization_id);
        $this->assertSame($res->json('data.id'), $log->subject_id);
        $this->assertSame('mechanic', $log->after['role']);
    }

    public function test_ubah_peran_mencatat_sebelum_dan_sesudah_dan_berlaku_segera(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $staff = $this->makeUser(Role::Cashier, Organization::find($owner->organization_id));
        $staffToken = $this->asToken($staff);
        $this->withToken($staffToken)->getJson('/api/v1/users')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->as($owner)->patchJson("/api/v1/users/{$staff->id}/role", ['role' => 'owner'])->assertOk();

        $log = AuditLog::where('action', 'user.role_changed')->firstOrFail();
        $this->assertSame(['role' => 'cashier'], $log->before);
        $this->assertSame(['role' => 'owner'], $log->after);

        // token lama yang sama langsung memakai peran baru
        $this->app['auth']->forgetGuards();
        $this->withToken($staffToken)->getJson('/api/v1/users')->assertOk();
    }

    public function test_cabut_akses_mematikan_token_dan_tercatat(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $staff = $this->makeUser(Role::Mechanic, Organization::find($owner->organization_id));
        $staffToken = $this->asToken($staff);

        $this->as($owner)->postJson("/api/v1/users/{$staff->id}/revoke")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.access_revoked', 'subject_id' => $staff->id]);

        $this->app['auth']->forgetGuards();
        $this->withToken($staffToken)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_peran_selain_pemilik_ditolak_server(): void
    {
        $org = Organization::factory()->create();
        foreach ([Role::Cashier, Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $u = $this->makeUser($role, $org);
            $this->as($u)->getJson('/api/v1/users')->assertForbidden();
            $this->as($u)->postJson('/api/v1/users', ['name' => 'X', 'email' => "x{$role->value}@example.test", 'password' => 'sandi-awal-12345', 'role' => 'owner'])->assertForbidden();
            $this->as($u)->getJson('/api/v1/audit-logs')->assertForbidden();
        }
        $this->assertSame(0, AuditLog::count());
    }

    public function test_pemilik_tidak_bisa_menyentuh_pengguna_organisasi_lain(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $other = $this->makeUser(Role::Cashier);
        $this->as($owner)->patchJson("/api/v1/users/{$other->id}/role", ['role' => 'owner'])->assertNotFound();
        $this->as($owner)->postJson("/api/v1/users/{$other->id}/revoke")->assertNotFound();
        $this->assertSame(Role::Cashier, $other->fresh()->role);
    }

    public function test_tidak_bisa_ubah_peran_atau_cabut_akses_diri_sendiri(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $this->as($owner)->patchJson("/api/v1/users/{$owner->id}/role", ['role' => 'cashier'])->assertStatus(422);
        $this->as($owner)->postJson("/api/v1/users/{$owner->id}/revoke")->assertStatus(422);
    }

    public function test_pemilik_hanya_melihat_log_organisasinya(): void
    {
        $owner = $this->makeUser(Role::Owner);
        AuditLog::create(['organization_id' => $owner->organization_id, 'action' => 'a']);
        AuditLog::create(['organization_id' => Organization::factory()->create()->id, 'action' => 'b']);

        $res = $this->as($owner)->getJson('/api/v1/audit-logs')->assertOk();
        $this->assertSame(['a'], collect($res->json('data'))->pluck('action')->all());
    }

    public function test_log_audit_tidak_bisa_diubah_atau_dihapus(): void
    {
        $log = AuditLog::create(['action' => 'x']);

        try {
            $log->update(['action' => 'y']);
            $this->fail('update model harus ditolak');
        } catch (LogicException) {
        }
        try {
            $log->delete();
            $this->fail('delete model harus ditolak');
        } catch (LogicException) {
        }
        // query mentah pun ditolak oleh trigger basis data
        foreach ([fn () => DB::table('audit_logs')->update(['action' => 'z']), fn () => DB::table('audit_logs')->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('query mentah harus ditolak');
            } catch (QueryException $e) {
                $this->assertStringContainsString('audit_logs tidak boleh diubah atau dihapus', $e->getMessage());
            }
        }
        $this->assertSame('x', $log->fresh()->action);
    }

    public function test_tidak_ada_rute_ubah_atau_hapus_log_audit(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'audit-logs'));
        $this->assertCount(1, $routes);
        $this->assertSame(['GET', 'HEAD'], $routes->first()->methods());
    }

    public function test_perintah_buat_pemilik(): void
    {
        $this->artisan('bengkel:buat-pemilik', ['organisasi' => 'Bengkel Uji', 'email' => 'p@example.test'])
            ->expectsQuestion('Kata sandi (minimal 10 karakter)', 'sandi-pemilik-123')
            ->assertSuccessful();
        $this->assertSame(Role::Owner, User::where('email', 'p@example.test')->firstOrFail()->role);
    }
}
