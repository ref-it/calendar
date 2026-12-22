<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('canteens', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('external_id');
            $table->json('menu')->nullable();
            $table->date('menu_date')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();
        });

        Schema::create('monitors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->json('slides');
            $table->unsignedSmallInteger('slide_duration')->default(12);
            $table->string('theme', 8)->default('dark');
            $table->json('group_ids')->nullable();
            $table->json('location_ids')->nullable();
            $table->json('tag_ids')->nullable();
            $table->unsignedSmallInteger('event_days')->default(14);
            $table->unsignedSmallInteger('event_limit')->default(10);
            $table->string('dwd_station_id', 8)->nullable();
            $table->string('nina_ars', 12)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('canteen_monitor', function (Blueprint $table) {
            $table->foreignId('canteen_id')->constrained()->cascadeOnDelete();
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->primary(['canteen_id', 'monitor_id']);
        });

        Schema::create('weather_forecasts', function (Blueprint $table) {
            $table->string('station_id', 8)->primary();
            $table->json('data');
            $table->timestamp('fetched_at');
        });

        Schema::create('warnings', function (Blueprint $table) {
            $table->id();
            $table->string('ars', 12)->index();
            $table->string('identifier');
            $table->string('severity')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamp('onset')->nullable();
            $table->timestamp('expires')->nullable();
            $table->timestamps();
            $table->unique(['ars', 'identifier']);
        });

        Schema::create('monitor_icons', function (Blueprint $table) {
            $table->id();
            $table->string('keywords');
            $table->string('icon', 64);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $icons = [
            ['keywords' => 'Wein, Wine', 'icon' => 'wine-glass'],
            ['keywords' => '2000er', 'icon' => '2'],
            ['keywords' => '90er, 90s', 'icon' => '9'],
            ['keywords' => '80er, 80s', 'icon' => '8'],
            ['keywords' => 'Brunch, Frühstück, Küche', 'icon' => 'utensils'],
            ['keywords' => 'Campus Noir', 'icon' => 'moon'],
            ['keywords' => 'Turnier', 'icon' => 'trophy'],
            ['keywords' => 'Elektro, Electro', 'icon' => 'bolt'],
            ['keywords' => 'Africa', 'icon' => 'earth-africa'],
            ['keywords' => 'Latin', 'icon' => 'earth-americas'],
            ['keywords' => 'Jamsession, Jam Session', 'icon' => 'guitar'],
            ['keywords' => 'Walpurgisnacht, LiC', 'icon' => 'star'],
            ['keywords' => 'Techno, Tech', 'icon' => 'headphones'],
            ['keywords' => 'Cocktail', 'icon' => 'martini-glass-citrus'],
            ['keywords' => 'Beerpong, Bierpong', 'icon' => 'table-tennis-paddle-ball'],
            ['keywords' => 'Kunst', 'icon' => 'palette'],
            ['keywords' => 'HFC, Film, Kino', 'icon' => 'film'],
            ['keywords' => 'Rotation', 'icon' => 'rotate'],
            ['keywords' => 'Vortrag', 'icon' => 'person-chalkboard'],
            ['keywords' => 'Fluten', 'icon' => 'shower'],
            ['keywords' => 'Weihnacht', 'icon' => 'sleigh'],
            ['keywords' => 'Bier, Beer', 'icon' => 'beer-mug-empty'],
            ['keywords' => 'Beach, DJ-Café', 'icon' => 'umbrella-beach'],
            ['keywords' => 'Karaoke', 'icon' => 'microphone-lines'],
            ['keywords' => 'Kniffel, Spieleabend', 'icon' => 'dice'],
            ['keywords' => 'Kostüm, Costume, Fasching', 'icon' => 'mask'],
            ['keywords' => 'Neujahr', 'icon' => 'calendar-plus'],
            ['keywords' => 'Cantina', 'icon' => 'bottle-droplet'],
            ['keywords' => 'Halloween, Helloween', 'icon' => 'ghost'],
            ['keywords' => 'House', 'icon' => 'house'],
            ['keywords' => 'India', 'icon' => 'earth-asia'],
            ['keywords' => 'Klugscheißen, Quiz', 'icon' => 'brain'],
            ['keywords' => 'Grillen, Grill, BBQ', 'icon' => 'fire'],
            ['keywords' => 'Sport, Training', 'icon' => 'person-running'],
            ['keywords' => 'Party', 'icon' => 'champagne-glasses'],
        ];

        DB::table('monitor_icons')->insert(array_map(fn (array $row, int $index) => $row + ['sort_order' => $index, 'created_at' => now(), 'updated_at' => now()], $icons, array_keys($icons)));

        Schema::create('slides', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 8);
            $table->unsignedSmallInteger('duration')->nullable();
            $table->string('background', 7)->default('#000000');
            $table->boolean('is_enabled')->default(true);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->json('weekdays')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->timestamps();
        });

        Schema::create('slide_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('slide_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('mime_type');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamps();
        });

        Schema::create('monitor_slide', function (Blueprint $table) {
            $table->foreignId('monitor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('slide_id')->constrained()->cascadeOnDelete();
            $table->primary(['monitor_id', 'slide_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_icons');
        Schema::dropIfExists('monitor_slide');
        Schema::dropIfExists('slide_sources');
        Schema::dropIfExists('slides');
        Schema::dropIfExists('warnings');
        Schema::dropIfExists('weather_forecasts');
        Schema::dropIfExists('canteen_monitor');
        Schema::dropIfExists('monitors');
        Schema::dropIfExists('canteens');
    }
};
