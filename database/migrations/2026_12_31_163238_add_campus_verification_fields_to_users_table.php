<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('campus_email_domain', 120)->nullable()->after('school_email')->index();
            $table->string('campus_institution', 160)->nullable()->after('campus_email_domain');
            $table->string('campus_email_hash', 64)->nullable()->unique()->after('campus_institution');
            $table->timestamp('campus_verified_at')->nullable()->after('campus_email_hash')->index();
        });

        // The old school-email flow accepted any address. Clear it so members
        // re-verify against the new allowlisted campus domains.
        DB::table('users')->update([
            'school_email' => null,
            'school_verified_at' => null,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['campus_email_hash']);
            $table->dropIndex(['campus_email_domain']);
            $table->dropIndex(['campus_verified_at']);
            $table->dropColumn([
                'campus_email_domain',
                'campus_institution',
                'campus_email_hash',
                'campus_verified_at',
            ]);
        });
    }
};
