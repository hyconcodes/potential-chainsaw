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
        Schema::table('profiles', function (Blueprint $table) {
            $table->boolean('is_incognito')->default(false)->after('avatar_id')->index();
        });

        DB::table('profiles')
            ->where('visibility', 'private')
            ->update(['is_incognito' => true]);

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex(['visibility']);
            $table->dropColumn('visibility');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('visibility', 10)->nullable()->after('avatar_id')->index();
        });

        DB::table('profiles')
            ->where('is_incognito', true)
            ->update(['visibility' => 'private']);

        DB::table('profiles')
            ->where('is_incognito', false)
            ->update(['visibility' => 'public']);

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex(['is_incognito']);
            $table->dropColumn('is_incognito');
        });
    }
};
