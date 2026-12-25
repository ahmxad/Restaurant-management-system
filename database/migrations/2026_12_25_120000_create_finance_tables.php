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
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('opening_float');
            $table->foreignId('opened_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('opened_by_name');
            $table->timestamp('opened_at');
            $table->bigInteger('expected')->nullable()->comment('What the records say at closing');
            $table->unsignedBigInteger('counted')->nullable()->comment('What was in the till');
            $table->foreignId('closed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closed_by_name')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('note')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX cash_sessions_one_open ON cash_sessions ((true)) WHERE closed_at IS NULL');
        DB::statement('ALTER TABLE cash_sessions ADD CONSTRAINT cash_sessions_closed_check CHECK ((closed_at IS NULL) = (counted IS NULL) AND (closed_at IS NULL) = (expected IS NULL))');

        // Cash that enters or leaves the till without an order. Rows are only ever added.
        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_session_id')->index()->constrained()->restrictOnDelete();
            $table->bigInteger('amount')->comment('Negative when cash leaves');
            $table->string('reason');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->timestamp('created_at');
        });

        DB::statement('ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_check CHECK (amount <> 0)');

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('cash_session_id')->nullable()->index()->comment('The till that was open')->constrained()->restrictOnDelete();
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_check CHECK (amount > 0 AND (received IS NULL OR received >= amount) AND (kind <> 'payment') = (reason IS NOT NULL))");

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        // Expenses are never edited. A wrong one is voided with a reason and entered again.
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->index()->constrained()->restrictOnDelete();
            $table->date('spent_on')->index();
            $table->unsignedBigInteger('amount');
            $table->string('tender');
            $table->string('description');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->timestamp('voided_at')->nullable();
            $table->string('voided_by_name')->nullable();
            $table->string('void_reason')->nullable();
            $table->timestamps();
        });

        DB::statement('ALTER TABLE expenses ADD CONSTRAINT expenses_check CHECK (amount > 0 AND (voided_at IS NULL) = (void_reason IS NULL))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');

        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_check');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_check CHECK (amount > 0 AND (received IS NULL OR received >= amount) AND (kind = 'refund') = (reason IS NOT NULL)) NOT VALID");
        Schema::table('payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('cash_session_id'));

        Schema::dropIfExists('cash_movements');
        Schema::dropIfExists('cash_sessions');
    }
};
