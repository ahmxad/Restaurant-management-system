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
            $table->string('customer_phone')->nullable()->comment('Only a guest at the counter may leave it out')->change();
            $table->string('channel')->default('website');
            $table->foreignId('placed_by_id')->nullable()->comment('Staff who entered the order')->constrained('users')->nullOnDelete();
            $table->string('placed_by_name')->nullable()->comment('Copied, so it survives a deleted account');
            $table->unsignedBigInteger('discount')->default(0)->comment('The sum of order_discounts');
            $table->index('created_at');
        });

        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_amounts_check');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (subtotal >= 0 AND delivery_fee >= 0 AND discount BETWEEN 0 AND subtotal AND total = subtotal + delivery_fee - discount)');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_phone_check CHECK (channel = 'counter' OR customer_phone IS NOT NULL)");

        Schema::create('order_discounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('label')->comment('The reason, or what the guest used');
            $table->unsignedBigInteger('amount');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name')->nullable();
            $table->timestamps();
        });

        // Money that moved. Rows are only ever added; a mistake is corrected with a refund.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->restrictOnDelete();
            $table->string('kind');
            $table->string('tender');
            $table->unsignedBigInteger('amount')->comment('Always positive; the kind gives the direction');
            $table->unsignedBigInteger('received')->nullable()->comment('Cash handed over, before change');
            $table->string('reason')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->timestamp('created_at')->index();
        });

        DB::statement('ALTER TABLE order_discounts ADD CONSTRAINT order_discounts_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_check CHECK (amount > 0 AND (received IS NULL OR received >= amount) AND (kind = 'refund') = (reason IS NOT NULL))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_discounts');

        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_phone_check');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_amounts_check');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropConstrainedForeignId('placed_by_id');
            $table->dropColumn(['channel', 'placed_by_name', 'discount']);
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (subtotal >= 0 AND delivery_fee >= 0 AND total = subtotal + delivery_fee) NOT VALID');
    }
};
