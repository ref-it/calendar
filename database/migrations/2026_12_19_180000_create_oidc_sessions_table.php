<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zuordnung der Sitzungen beim Identity Provider (sid) zu Laravel-Sitzungen,
 * damit eine Abmeldung beim IdP (Back-Channel-Logout) die Sitzung hier beendet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oidc_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('sid')->index();
            $table->string('session_id')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oidc_sessions');
    }
};
