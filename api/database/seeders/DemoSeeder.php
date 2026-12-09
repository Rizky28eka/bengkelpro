<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Data demo FIKTIF untuk tiap peran. Nama, nomor, dan plat dikarang; email memakai domain
 * cadangan example.test. Kata sandi demo hanya untuk pengembangan lokal; seeder menolak berjalan di produksi.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'demo-bengkel-123';

    public const SLUG = 'bengkel-contoh';

    /** @var array<string, Role> */
    public const ACCOUNTS = [
        'pemilik@example.test' => Role::Owner,
        'kasir@example.test' => Role::Cashier,
        'montir@example.test' => Role::Mechanic,
        'gudang@example.test' => Role::Warehouse,
        'pelanggan@example.test' => Role::Customer,
    ];

    public function run(): void
    {
        if (app()->environment('production') && ! config('bengkelpro.demo')) {
            throw new RuntimeException('Data demo tidak boleh dimuat di produksi.');
        }

        $org = Organization::firstOrCreate(['slug' => self::SLUG], ['name' => 'Bengkel Contoh Maju (fiktif)']);
        $users = [];
        foreach (self::ACCOUNTS as $email => $role) {
            $u = User::firstOrNew(['email' => $email]);
            $u->fill(['name' => $role->label().' Demo', 'password' => self::PASSWORD]);
            $u->organization_id = $org->id;
            $u->role = $role;
            $u->save();
            $users[$role->value] = $u;
        }

        if (Customer::withoutGlobalScopes()->where('organization_id', $org->id)->exists()) {
            return; // idempoten
        }

        $make = fn (string $class, array $attrs) => tap(new $class, function ($m) use ($attrs, $org) {
            $m->forceFill($attrs + ['organization_id' => $org->id])->save();
        });

        $oil = $make(CatalogItem::class, ['type' => 'part', 'name' => 'Oli mesin 1L', 'sku' => 'OLI-1L', 'price' => 60000, 'stock' => 24, 'reorder_point' => 6]);
        $pads = $make(CatalogItem::class, ['type' => 'part', 'name' => 'Kampas rem depan', 'sku' => 'KRD-01', 'price' => 85000, 'stock' => 3, 'reorder_point' => 4]);
        $tune = $make(CatalogItem::class, ['type' => 'service', 'name' => 'Servis ringan', 'price' => 75000, 'stock' => 0]);

        $budi = $make(Customer::class, ['name' => 'Budi Contoh', 'phone' => '081200000001', 'user_id' => $users['customer']->id]);
        $sari = $make(Customer::class, ['name' => 'Sari Fiktif', 'phone' => '081200000002']);
        $v1 = $make(Vehicle::class, ['customer_id' => $budi->id, 'plate' => 'B 1234 XYZ', 'brand' => 'Honda', 'model' => 'Beat', 'last_odometer_km' => 15200]);
        $v2 = $make(Vehicle::class, ['customer_id' => $sari->id, 'plate' => 'D 4321 AB', 'brand' => 'Toyota', 'model' => 'Avanza', 'last_odometer_km' => 48000]);

        $wo1 = $make(WorkOrder::class, ['vehicle_id' => $v1->id, 'customer_id' => $budi->id, 'mechanic_id' => $users['mechanic']->id,
            'number' => 'WO-DEMO-001', 'status' => WorkOrderStatus::InProgress, 'complaint' => 'Rem berbunyi saat direm', 'odometer_in_km' => 15200]);
        $wo2 = $make(WorkOrder::class, ['vehicle_id' => $v2->id, 'customer_id' => $sari->id,
            'number' => 'WO-DEMO-002', 'status' => WorkOrderStatus::Pending, 'complaint' => 'Ganti oli rutin', 'odometer_in_km' => 48000]);

        OrderItem::create(['work_order_id' => $wo1->id, 'catalog_item_id' => $pads->id, 'type' => 'part', 'name' => $pads->name, 'quantity' => 1, 'unit_price' => $pads->price]);
        OrderItem::create(['work_order_id' => $wo1->id, 'catalog_item_id' => $tune->id, 'type' => 'service', 'name' => $tune->name, 'quantity' => 1, 'unit_price' => $tune->price]);
        $make(Payment::class, ['work_order_id' => $wo1->id, 'received_by' => $users['cashier']->id, 'method' => 'cash', 'amount' => 50000, 'is_deposit' => true, 'paid_at' => now()]);
        OrderItem::create(['work_order_id' => $wo2->id, 'catalog_item_id' => $oil->id, 'type' => 'part', 'name' => $oil->name, 'quantity' => 1, 'unit_price' => $oil->price]);

        // riwayat: satu order sudah diambil dan lunas, satu selesai menunggu pembayaran
        $oil->forceFill(['warranty_days' => 30, 'warranty_km' => 2000])->save();
        $rina = $make(Customer::class, ['name' => 'Rina Peraga', 'phone' => '081200000003']);
        $v3 = $make(Vehicle::class, ['customer_id' => $rina->id, 'plate' => 'F 2468 CD', 'brand' => 'Yamaha', 'model' => 'NMAX', 'last_odometer_km' => 8400]);
        $v4 = $make(Vehicle::class, ['customer_id' => $rina->id, 'plate' => 'B 9090 KLM', 'brand' => 'Daihatsu', 'model' => 'Xenia', 'last_odometer_km' => 91200]);
        $history = [
            ['WO-DEMO-003', $v3, WorkOrderStatus::PickedUp, 'Servis berkala', [[$oil, 1], [$tune, 1]], 135000, now()->subDays(12)],
            ['WO-DEMO-004', $v4, WorkOrderStatus::Done, 'Rem kurang pakem', [[$pads, 1], [$tune, 1]], 60000, now()->subDay()],
            ['WO-DEMO-005', $v1, WorkOrderStatus::PickedUp, 'Ganti oli', [[$oil, 1]], 60000, now()->subDays(45)],
        ];
        foreach ($history as [$number, $vehicle, $status, $complaint, $lines, $paid, $when]) {
            $order = $make(WorkOrder::class, [
                'vehicle_id' => $vehicle->id, 'customer_id' => $vehicle->customer_id, 'mechanic_id' => $users['mechanic']->id,
                'number' => $number, 'status' => $status, 'complaint' => $complaint, 'odometer_in_km' => $vehicle->last_odometer_km,
                'created_at' => $when, 'completed_at' => $when,
                'picked_up_at' => $status === WorkOrderStatus::PickedUp ? $when : null,
            ]);
            foreach ($lines as [$item, $qty]) {
                OrderItem::create(['work_order_id' => $order->id, 'catalog_item_id' => $item->id, 'type' => $item->type, 'name' => $item->name, 'quantity' => $qty, 'unit_price' => $item->price]);
            }
            $make(Payment::class, ['work_order_id' => $order->id, 'received_by' => $users['cashier']->id, 'method' => 'transfer', 'amount' => $paid, 'is_deposit' => false, 'paid_at' => $when]);
        }

        $make(Reminder::class, ['vehicle_id' => $v1->id, 'due_odometer_km' => 17000, 'note' => 'Ganti oli berikutnya']);
        $make(Reminder::class, ['vehicle_id' => $v2->id, 'due_date' => now()->addDays(3)->toDateString(), 'note' => 'Servis berkala 6 bulan']);
    }
}
