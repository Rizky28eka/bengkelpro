<?php

namespace Tests\Feature;

use App\Console\Commands\PermissionsDocs;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WorkOrder;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/** Satu tes per sel matriks izin (aksi × peran), lewat Gate yang sama dengan yang dipakai endpoint. */
class PermissionMatrixTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    /** @return iterable<string, array{string, Role}> */
    public static function cells(): iterable
    {
        foreach (Permissions::abilities() as $ability) {
            foreach (Role::cases() as $role) {
                yield "$ability × {$role->value}" => [$ability, $role];
            }
        }
    }

    /** Membuat sumber daya untuk aksi itu: milik $user, atau bukan milik siapa pun di organisasi yang sama. */
    private function resource(string $ability, User $user, bool $owned): ?object
    {
        $org = Organization::find($user->organization_id);
        $customer = Customer::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $owned && $user->role === Role::Customer ? $user->id : null,
        ]);
        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id]);
        $order = WorkOrder::factory()->create([
            'vehicle_id' => $vehicle->id,
            'mechanic_id' => $owned && $user->role === Role::Mechanic ? $user->id : null,
        ]);

        return match (explode('.', $ability)[0]) {
            'customer' => $customer,
            'vehicle' => $vehicle,
            'workorder', 'orderitem', 'estimate', 'inspection' => $order,
            'payment' => Payment::factory()->create(['work_order_id' => $order->id]),
            'reminder' => Reminder::factory()->create(['vehicle_id' => $vehicle->id]),
            'warranty' => tap(new Warranty(['vehicle_id' => $vehicle->id, 'work_order_id' => $order->id, 'order_item_id' => $order->items()->create(['type' => 'part', 'name' => 'x', 'quantity' => 1, 'unit_price' => 1])->id, 'name' => 'x', 'valid_until_date' => today()]), function (Warranty $w) use ($org) {
                $w->organization_id = $org->id;
                $w->save();
            }),
            default => null, // aksi tanpa sumber daya (katalog, laporan, pengguna, ...)
        };
    }

    #[DataProvider('cells')]
    public function test_sel_matriks(string $ability, Role $role): void
    {
        $user = $this->makeUser($role);
        $cell = Permissions::cell($ability, $role);
        $gate = Gate::forUser($user);

        match ($cell) {
            Permissions::ALLOW => $this->assertTrue($gate->allows($ability, $this->resource($ability, $user, true)), 'harus boleh'),
            Permissions::DENY => $this->assertFalse($gate->allows($ability, $this->resource($ability, $user, true)), 'harus ditolak'),
            Permissions::OWN => $this->assertOwnCell($gate, $ability, $user),
        };
    }

    private function assertOwnCell(\Illuminate\Contracts\Auth\Access\Gate $gate, string $ability, User $user): void
    {
        $this->assertTrue($gate->allows($ability), 'daftar (tanpa sumber daya) boleh, lalu difilter ke milik sendiri');
        $this->assertTrue($gate->allows($ability, $this->resource($ability, $user, true)), 'milik sendiri boleh');
        $this->assertFalse($gate->allows($ability, $this->resource($ability, $user, false)), 'bukan milik sendiri ditolak');
    }

    #[DataProvider('cells')]
    public function test_organisasi_lain_selalu_ditolak(string $ability, Role $role): void
    {
        $user = $this->makeUser($role);
        $resource = $this->resource($ability, $this->makeUser($role), true);
        if ($resource === null) {
            $this->markTestSkipped('aksi tanpa sumber daya terikat organisasi');
        }
        $this->assertFalse(Gate::forUser($user)->allows($ability, $resource));
    }

    public function test_pengguna_dicabut_ditolak_di_semua_aksi(): void
    {
        $owner = $this->makeUser(Role::Owner);
        $owner->forceFill(['revoked_at' => now()])->save();
        foreach (Permissions::abilities() as $ability) {
            $this->assertFalse(Gate::forUser($owner)->allows($ability), $ability);
        }
    }

    public function test_aksi_tak_dikenal_ditolak(): void
    {
        $this->assertFalse(Permissions::cell('tidak.ada', Role::Owner) === Permissions::ALLOW);
    }

    public function test_dokumen_peran_sinkron_dengan_kode(): void
    {
        $doc = (string) file_get_contents(PermissionsDocs::docPath());
        $this->assertSame($doc, PermissionsDocs::render($doc), 'jalankan: php artisan permissions:docs');
    }
}
