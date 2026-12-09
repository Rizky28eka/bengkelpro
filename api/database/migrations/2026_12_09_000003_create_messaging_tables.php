<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3); // out | in
            $table->string('channel', 12)->default('whatsapp');
            $table->string('phone', 20);
            $table->string('body', 1000);
            $table->string('idempotency_key', 120)->nullable();
            $table->string('status', 10); // sent | delivered | read | failed | received
            $table->string('provider_id', 80)->nullable()->unique();
            $table->string('error', 200)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'idempotency_key']); // percobaan ulang tidak menggandakan pesan
        });

        Schema::create('sandbox_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('to');
            $table->string('subject');
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sandbox_emails');
        Schema::dropIfExists('messages');
    }
};
