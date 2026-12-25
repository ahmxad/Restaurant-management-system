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
            $table->renameColumn('idempotency_key', 'token_hash');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('token_hash', 64)->comment('SHA-256 of the cart token. Unique, so one cart makes one order')->change();
            $table->string('status')->default('placed')->index();
        });

        // Keys that were stored as they are become hashes too.
        DB::statement("UPDATE orders SET token_hash = encode(sha256(convert_to(token_hash, 'UTF8')), 'hex')");

        Schema::create('order_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->comment('Copied, so the history survives a deleted account');
            $table->string('reason')->nullable();
            $table->timestamp('created_at');
        });

        DB::statement("ALTER TABLE order_status_changes ADD CONSTRAINT order_status_changes_reason_check CHECK ((status = 'cancelled') = (reason IS NOT NULL))");
    }

    /**
     * Reverse the migrations. A hash cannot be turned back into a key, so the column keeps its text type.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_status_changes');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('status');
            $table->renameColumn('token_hash', 'idempotency_key');
        });
    }
};
