<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_days')->nullable();
            $table->unsignedInteger('warranty_km')->nullable();
        });

        Schema::create('warranties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('work_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('valid_until_date');
            $table->unsignedInteger('valid_until_odometer')->nullable();
            $table->timestamps();
        });

        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warranty_id')->unique()->constrained()->cascadeOnDelete(); // satu klaim per garansi
            $table->foreignId('claim_work_order_id')->constrained('work_orders')->restrictOnDelete();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('reminders', function (Blueprint $table) {
            $table->string('kind', 10)->default('service'); // service | warranty
            $table->foreignId('warranty_id')->nullable()->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warranty_id');
            $table->dropColumn('kind');
        });
        Schema::dropIfExists('warranty_claims');
        Schema::dropIfExists('warranties');
        Schema::table('catalog_items', function (Blueprint $table) {
            $table->dropColumn(['warranty_days', 'warranty_km']);
        });
    }
};
