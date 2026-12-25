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
        Schema::create('holiday_closures', function (Blueprint $table) {
            $table->id();
            $table->string('reason');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE holiday_closures ADD CONSTRAINT holiday_closures_dates_check CHECK (ends_on >= starts_on)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('holiday_closures');
    }
};
