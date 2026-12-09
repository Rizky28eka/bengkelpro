<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('work_order_id')->unique()->constrained()->cascadeOnDelete(); // satu inspeksi per order
            $table->foreignId('inspector_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signature_name', 100)->nullable();
            $table->string('signature_key')->nullable();
            $table->timestamp('signed_at')->nullable(); // terisi = daftar periksa terkunci
            $table->timestamps();
        });

        Schema::create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->string('category', 60);
            $table->string('condition', 10); // baik | perhatian | rusak
            $table->string('notes', 300)->nullable();
            $table->string('photo_key')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_items');
        Schema::dropIfExists('inspections');
    }
};
