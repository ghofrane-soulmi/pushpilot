<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            // The release that was live before this deployment switched `current`:
            // the target of an automatic rollback (PRJ-8).
            $table->string('previous_release', 20)->nullable()->after('release_name');
        });
    }

    public function down(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->dropColumn('previous_release');
        });
    }
};
