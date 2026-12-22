<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('canteens', function (Blueprint $table) {
            $table->unsignedInteger('english_external_id')->nullable()->after('external_id');
            $table->json('english_menu')->nullable()->after('menu');
        });
    }

    public function down(): void
    {
        Schema::table('canteens', function (Blueprint $table) {
            $table->dropColumn(['english_external_id', 'english_menu']);
        });
    }
};
