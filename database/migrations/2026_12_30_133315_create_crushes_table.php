<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crushes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('crush_type_id')->nullable()->constrained('crush_types')->nullOnDelete();

            $table->string('type_name', 60);
            $table->string('type_emoji', 16)->nullable();
            $table->unsignedInteger('price_coins');
            $table->unsignedInteger('recipient_coins');
            $table->string('decline_placeholder', 120)->nullable();
            $table->json('decline_suggestions')->nullable();

            $table->string('status', 16)->index();
            $table->string('pending_key', 64)->nullable()->unique();
            $table->string('decline_reason', 200)->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamps();

            $table->index(['recipient_id', 'status']);
            $table->index(['sender_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crushes');
    }
};
