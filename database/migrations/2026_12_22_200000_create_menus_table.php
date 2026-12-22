<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('icon', 64)->nullable();
            $table->string('currency', 5)->default('€');
            $table->json('products');
            $table->timestamps();
        });

        Schema::create('event_menu', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_id')->constrained()->cascadeOnDelete();
            $table->primary(['event_id', 'menu_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_menu');
        Schema::dropIfExists('menus');
    }
};
