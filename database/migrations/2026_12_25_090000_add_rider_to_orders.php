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
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('rider_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('rider_name')->nullable()->comment('Copied, so it survives a deleted account');
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_rider_check CHECK (rider_name IS NULL OR type = 'delivery')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_rider_check');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rider_id');
            $table->dropColumn('rider_name');
        });
    }
};
