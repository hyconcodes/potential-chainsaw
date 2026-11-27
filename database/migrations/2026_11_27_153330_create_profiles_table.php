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
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('avatar_id')->nullable()->constrained()->nullOnDelete();

            $table->string('visibility', 10)->nullable()->index();
            $table->string('gender', 10)->index();
            $table->string('interested_in', 10)->nullable()->index();
            $table->date('date_of_birth');

            $table->text('bio')->nullable();
            $table->string('department', 120)->nullable();
            $table->string('level', 30)->nullable();
            $table->string('work', 120)->nullable();

            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state', 80)->nullable();

            $table->json('details')->nullable();
            $table->timestamp('onboarded_at')->nullable()->index();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
