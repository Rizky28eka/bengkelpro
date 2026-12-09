<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('type', 10); // service | part
            $table->string('name');
            $table->string('sku', 40)->nullable();
            $table->unsignedBigInteger('price'); // rupiah
            $table->unsignedInteger('stock')->default(0); // hanya bermakna untuk suku cadang; unsigned = tidak bisa negatif
            $table->unsignedInteger('reorder_point')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['organization_id', 'sku']);
            $table->index(['organization_id', 'type', 'name']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('catalog_item_id')->nullable()->after('work_order_id')->constrained('catalog_items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['catalog_item_id']);
            $table->dropColumn('catalog_item_id');
        });
        Schema::dropIfExists('catalog_items');
    }
};
