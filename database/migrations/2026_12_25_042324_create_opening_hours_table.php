<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('opening_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday')->comment('0 is Sunday');
            $table->time('starts_at');
            $table->time('ends_at')->comment('At or before starts_at means the next day');
            $table->timestamps();

            $table->unique(['weekday', 'starts_at']);
        });

        DB::statement('ALTER TABLE opening_hours ADD CONSTRAINT opening_hours_weekday_check CHECK (weekday BETWEEN 0 AND 6)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('opening_hours');
    }
};
