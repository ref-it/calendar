<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_texts', function (Blueprint $table) {
            $table->id();
            $table->string('type')->unique(); // imprint, privacy, accessibility
            $table->text('content')->nullable(); // Markdown
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_texts');
    }
};
