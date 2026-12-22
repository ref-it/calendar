<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('closing')->default(false);
        });

        Schema::table('monitors', function (Blueprint $table) {
            $table->json('closed_messages')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->dropColumn('closed_messages');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('closing');
        });
    }
};
