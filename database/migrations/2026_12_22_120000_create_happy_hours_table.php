<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('happy_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('drink', 40);
            $table->string('price', 20);
            $table->string('info', 80)->nullable();
            $table->timestamps();

            $table->index(['ends_at', 'starts_at']);
        });

        Schema::table('monitors', function (Blueprint $table) {
            $table->json('happy_hour_group_ids')->nullable()->after('tag_ids');
            $table->json('happy_hour_location_ids')->nullable()->after('happy_hour_group_ids');
        });
    }

    public function down(): void
    {
        Schema::table('monitors', function (Blueprint $table) {
            $table->dropColumn(['happy_hour_group_ids', 'happy_hour_location_ids']);
        });

        Schema::dropIfExists('happy_hours');
    }
};
