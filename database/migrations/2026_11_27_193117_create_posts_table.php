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
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body')->nullable();
            $table->foreignId('quoted_post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->boolean('is_anonymous')->default(false);
            $table->string('anon_name', 24)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['created_at', 'id']);
            $table->index(['user_id', 'created_at']);
            $table->index('is_anonymous');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
