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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('phone_key')->unique()->comment('The last ten digits, so +92 300 and 0300 are one person');
            $table->string('name');
            $table->string('phone');
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->index()->constrained()->nullOnDelete();
        });

        // Orders from before customers existed.
        DB::statement(<<<'SQL'
            INSERT INTO customers (phone_key, name, phone, created_at, updated_at)
            SELECT DISTINCT ON (key) key, customer_name, customer_phone, created_at, created_at
            FROM (SELECT *, right(regexp_replace(customer_phone, '\D', '', 'g'), 10) AS key FROM orders WHERE customer_phone IS NOT NULL) AS known
            ORDER BY key, id
            SQL);
        DB::statement("UPDATE orders SET customer_id = customers.id FROM customers WHERE phone_key = right(regexp_replace(customer_phone, '\D', '', 'g'), 10)");

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique()->comment('Always in capitals');
            $table->string('kind');
            $table->unsignedBigInteger('value')->comment('A percentage, or an amount in the smallest currency unit');
            $table->unsignedBigInteger('maximum_discount')->nullable();
            $table->unsignedBigInteger('minimum_order')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable()->comment('The last day it works');
            $table->unsignedInteger('total_limit')->nullable();
            $table->unsignedInteger('customer_limit')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_check CHECK (code = upper(code) AND value > 0 AND (kind <> 'percent' OR value <= 100) AND ends_on >= starts_on)");

        Schema::table('order_discounts', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->index()->constrained()->restrictOnDelete();
        });

        Schema::table('restaurant_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('loyalty_spend_per_point')->default(0)->comment('Money that earns one point. Zero switches loyalty off');
            $table->unsignedBigInteger('loyalty_point_value')->default(0)->comment('What one point is worth');
            $table->unsignedInteger('loyalty_expiry_days')->default(365)->comment('Zero means that points never expire');
        });

        // The points ledger. Entries are only ever added; "remaining" shows what is left of points that came in.
        Schema::create('loyalty_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('kind');
            $table->bigInteger('points')->comment('Negative when points leave');
            $table->unsignedBigInteger('remaining')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['customer_id', 'id']);
        });

        DB::statement('ALTER TABLE loyalty_entries ADD CONSTRAINT loyalty_entries_check CHECK (points <> 0 AND remaining BETWEEN 0 AND greatest(points, 0))');
        DB::statement("CREATE UNIQUE INDEX loyalty_entries_once ON loyalty_entries (order_id, kind) WHERE kind IN ('earned', 'spent', 'returned')");
        DB::statement('CREATE INDEX loyalty_entries_open ON loyalty_entries (expires_at) WHERE remaining > 0');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('loyalty_entries');
        Schema::table('restaurant_settings', fn (Blueprint $table) => $table->dropColumn(['loyalty_spend_per_point', 'loyalty_point_value', 'loyalty_expiry_days']));
        Schema::table('order_discounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('coupon_id'));
        Schema::dropIfExists('coupons');
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('customer_id'));
        Schema::dropIfExists('customers');
    }
};
