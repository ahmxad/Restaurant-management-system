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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->uuid('idempotency_key')->unique()->comment('One per cart, so a repeated submission finds the first order');
            $table->string('type');
            $table->string('payment_method');
            $table->string('customer_name');
            $table->string('customer_phone');
            $table->foreignId('delivery_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('delivery_zone_name')->nullable();
            $table->string('delivery_address')->nullable();
            $table->foreignId('dining_table_id')->nullable()->constrained()->nullOnDelete();
            $table->string('dining_table_name')->nullable();
            $table->timestamp('scheduled_for')->nullable()->comment('UTC. Null means as soon as possible');
            $table->text('note')->nullable();
            $table->unsignedBigInteger('subtotal')->comment('Smallest currency unit, like every amount here');
            $table->unsignedBigInteger('delivery_fee')->default(0);
            $table->unsignedBigInteger('total');
            $table->timestamps();
        });

        // Names and prices are copied, so menu edits and deletions never change an order.
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('menu_item_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('variant_name');
            $table->unsignedBigInteger('unit_price')->comment('The size alone, without extras');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedBigInteger('total')->comment('Size and extras, times the quantity');
            $table->timestamps();
        });

        Schema::create('order_item_add_ons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('add_on_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name');
            $table->string('name');
            $table->unsignedBigInteger('price');
            $table->timestamps();
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check CHECK (subtotal >= 0 AND delivery_fee >= 0 AND total = subtotal + delivery_fee)');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_destination_check CHECK (
            (type = 'delivery') = (delivery_address IS NOT NULL AND delivery_zone_name IS NOT NULL)
            AND (type = 'dine_in') = (dining_table_name IS NOT NULL)
        )");
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT order_items_amounts_check CHECK (quantity > 0 AND unit_price >= 0 AND total >= unit_price * quantity)');
        DB::statement('ALTER TABLE order_item_add_ons ADD CONSTRAINT order_item_add_ons_price_check CHECK (price >= 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_item_add_ons');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
