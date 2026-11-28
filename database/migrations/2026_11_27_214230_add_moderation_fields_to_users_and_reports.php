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
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('warned_at')->nullable()->after('school_verified_at');
            $table->timestamp('suspended_at')->nullable()->after('warned_at')->index();
            $table->timestamp('banned_at')->nullable()->after('suspended_at')->index();
        });

        Schema::table('reports', function (Blueprint $table) {
            $table->foreignId('resolved_by_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->after('resolved_by_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by_id');
            $table->dropColumn('resolved_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['suspended_at']);
            $table->dropIndex(['banned_at']);
            $table->dropColumn(['warned_at', 'suspended_at', 'banned_at']);
        });
    }
};
