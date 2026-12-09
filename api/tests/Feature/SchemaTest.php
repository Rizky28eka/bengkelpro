<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Organization;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrasi_turun_lalu_naik_lagi_di_basis_data_kosong(): void
    {
        Artisan::call('migrate:rollback', ['--step' => 100]);
        $this->assertFalse(Schema::hasTable('work_orders'));
        $this->assertFalse(Schema::hasColumn('users', 'role'));

        Artisan::call('migrate');
        foreach (['organizations', 'customers', 'vehicles', 'work_orders', 'order_items', 'payments', 'reminders', 'audit_logs'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->assertTrue(Schema::hasColumn('users', 'role'));
    }

    public function test_plat_unik_per_organisasi_tetapi_boleh_sama_antar_organisasi(): void
    {
        $a = Organization::factory()->create();
        $b = Organization::factory()->create();
        $ca = Customer::factory()->create(['organization_id' => $a->id]);
        $cb = Customer::factory()->create(['organization_id' => $b->id]);

        Vehicle::factory()->create(['customer_id' => $ca->id, 'plate' => 'B 1234 XY']);
        Vehicle::factory()->create(['customer_id' => $cb->id, 'plate' => 'B 1234 XY']); // organisasi lain: boleh

        $this->expectException(QueryException::class);
        Vehicle::factory()->create(['customer_id' => $ca->id, 'plate' => 'B 1234 XY']);
    }

    public function test_nomor_order_unik_per_organisasi(): void
    {
        $v = Vehicle::factory()->create();
        WorkOrder::factory()->create(['vehicle_id' => $v->id, 'number' => 'WO-1']);
        $this->expectException(QueryException::class);
        WorkOrder::factory()->create(['vehicle_id' => $v->id, 'number' => 'WO-1']);
    }

    public function test_kunci_asing_menolak_hapus_pelanggan_yang_punya_kendaraan(): void
    {
        $v = Vehicle::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('customers')->where('id', $v->customer_id)->delete();
    }

    public function test_kunci_asing_menolak_order_tanpa_kendaraan_valid(): void
    {
        $this->expectException(QueryException::class);
        DB::table('work_orders')->insert([
            'organization_id' => Organization::factory()->create()->id, 'vehicle_id' => 999, 'customer_id' => 999,
            'number' => 'X', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
