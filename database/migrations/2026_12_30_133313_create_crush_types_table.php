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
        Schema::create('crush_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('emoji', 16)->nullable();
            $table->unsignedInteger('price_coins');
            $table->unsignedInteger('recipient_coins');
            $table->string('decline_placeholder', 120)->nullable();
            $table->json('decline_suggestions')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crush_types');
    }
};
