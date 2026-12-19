<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Angaben für die öffentlichen Seiten der Gruppen und Orte: Logo, Website und
 * Social-Media-Links (JSON-Liste; text statt json wie bei locations.aliases).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->string('url', 2048)->nullable()->after('description');
            $table->string('logo_path')->nullable()->after('url');
            $table->text('social_links')->nullable()->after('logo_path');
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('url');
            $table->text('social_links')->nullable()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn(['url', 'logo_path', 'social_links']);
        });

        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['logo_path', 'social_links']);
        });
    }
};
