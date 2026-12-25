<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->char('currency', 3)->default('PKR');
            $table->string('currency_symbol', 8)->default('Rs');
            $table->unsignedTinyInteger('currency_decimals')->default(2);
            $table->string('timezone')->default('Asia/Karachi');
            $table->text('dine_in_note')->nullable();
            $table->text('pickup_note')->nullable();
            $table->text('delivery_note')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->dropColumn([
                'currency',
                'currency_symbol',
                'currency_decimals',
                'timezone',
                'dine_in_note',
                'pickup_note',
                'delivery_note',
            ]);
        });
    }
};
