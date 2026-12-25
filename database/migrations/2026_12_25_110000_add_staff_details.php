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
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable();
            $table->boolean('is_active')->default(true);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->comment('Copied, so it survives a deleted account');
            $table->timestamp('started_at')->index();
            $table->timestamp('ended_at')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX attendances_one_open ON attendances (user_id) WHERE ended_at IS NULL');
        DB::statement('ALTER TABLE attendances ADD CONSTRAINT attendances_time_check CHECK (ended_at >= started_at)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendances');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'is_active']);
        });
    }
};
