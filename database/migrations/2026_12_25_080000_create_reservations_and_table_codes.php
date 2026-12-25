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
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->string('qr_token', 40)->nullable()->unique()->comment('Random. Null means that the table has no working code');
        });

        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('reservation_minutes')->default(90)->comment('How long a reservation keeps its table');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index('dining_table_id');
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dining_table_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('pending');
            $table->string('name');
            $table->string('phone');
            $table->unsignedSmallInteger('party_size');
            $table->timestamp('starts_at')->index()->comment('UTC');
            $table->timestamp('ends_at')->comment('UTC');
            $table->string('note')->nullable();
            $table->foreignId('created_by_id')->nullable()->comment('Staff who took the booking; null for the website')->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_check CHECK (party_size > 0 AND ends_at > starts_at)');

        // The last word on double bookings: one table can never be kept twice at the same moment.
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap EXCLUDE USING gist (
            int8range(dining_table_id, dining_table_id, '[]') WITH &&,
            tsrange(starts_at, ends_at) WITH &&
        ) WHERE (status IN ('pending', 'confirmed', 'arrived'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservations');

        Schema::table('orders', fn (Blueprint $table) => $table->dropIndex(['dining_table_id']));
        Schema::table('restaurant_settings', fn (Blueprint $table) => $table->dropColumn('reservation_minutes'));
        Schema::table('dining_tables', fn (Blueprint $table) => $table->dropColumn('qr_token'));
    }
};
