<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class ReportExportOdometerTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-08 10:00:00');
        $this->org = Organization::factory()->create();
        $customer = Customer::factory()->create(['organization_id' => $this->org->id]);
        $this->vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'last_odometer_km' => 5000]);
    }

    public function test_ekspor_csv_laporan_harian_aman_dari_formula(): void
    {
        $order = WorkOrder::factory()->create(['vehicle_id' => $this->vehicle->id]);
        $order->items()->create(['type' => 'part', 'name' => '=HYPERLINK("x")', 'quantity' => 2, 'unit_price' => 1500]);

        $res = $this->actAs($this->makeUser(Role::Owner, $this->org))->get('/api/v1/reports/daily.csv?date=2026-12-08');

        $res->assertOk()->assertDownload('laporan-2026-12-08.csv');
        $csv = $res->streamedContent();
        $this->assertStringContainsString('Omzet,0', $csv);
        $this->assertStringContainsString('"Suku cadang",Jumlah,Nilai', $csv);
        $this->assertStringContainsString('"\'=HYPERLINK(""x"")",2,3000', $csv);
    }

    public function test_ekspor_csv_hanya_pemilik(): void
    {
        $this->actAs($this->makeUser(Role::Cashier, $this->org))->get('/api/v1/reports/daily.csv')->assertForbidden();
    }

    public function test_kilometer_boleh_mundur_hanya_dengan_koreksi_yang_tercatat(): void
    {
        $url = "/api/v1/vehicles/{$this->vehicle->id}";
        $this->actAs($this->makeUser(Role::Cashier, $this->org));

        $this->patchJson($url, ['last_odometer_km' => 4000])->assertJsonValidationErrors('last_odometer_km');
        $this->patchJson($url, ['last_odometer_km' => 4000, 'odometer_correction' => true])->assertOk();

        $this->assertSame(4000, $this->vehicle->fresh()->last_odometer_km);
        $this->assertDatabaseHas('audit_logs', ['action' => 'vehicle.odometer_corrected', 'subject_id' => $this->vehicle->id]);
    }
}
