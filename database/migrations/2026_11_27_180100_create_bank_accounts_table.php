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
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('bank_code', 20);
            $table->string('bank_name', 120);
            $table->string('account_number', 20);
            $table->string('account_name', 120);
            $table->string('currency', 3)->default('NGN');
            $table->string('destination_id')->nullable()->index();
            $table->string('destination_status', 30)->nullable();
            $table->boolean('is_usable')->default(true);
            $table->timestamp('last_resolved_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bank_accounts');
    }
};
