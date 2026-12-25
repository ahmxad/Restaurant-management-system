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
        Schema::create('menu_item_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday')->comment('0 is Sunday');
            $table->time('starts_at');
            $table->time('ends_at')->comment('At or before starts_at means the next day');
            $table->timestamps();

            $table->unique(['menu_item_id', 'weekday', 'starts_at']);
        });

        DB::statement('ALTER TABLE menu_item_schedules ADD CONSTRAINT menu_item_schedules_weekday_check CHECK (weekday BETWEEN 0 AND 6)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('menu_item_schedules');
    }
};
