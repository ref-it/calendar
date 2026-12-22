<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('last_round')->default(false);
        });

        Schema::table('monitors', function (Blueprint $table) {
            $table->renameColumn('happy_hour_group_ids', 'bar_group_ids');
            $table->renameColumn('happy_hour_location_ids', 'bar_location_ids');
        });
    }

    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->renameColumn('bar_group_ids', 'happy_hour_group_ids');
            $table->renameColumn('bar_location_ids', 'happy_hour_location_ids');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('last_round');
        });
    }
};
