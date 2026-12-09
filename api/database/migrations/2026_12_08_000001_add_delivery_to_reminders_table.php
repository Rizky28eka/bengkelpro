<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->foreignId('work_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 10)->default('pending')->index(); // pending | sent | failed
            $table->string('last_error', 200)->nullable();
            $table->date('dispatched_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reminders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_order_id');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'last_error', 'dispatched_on']);
        });
    }
};
