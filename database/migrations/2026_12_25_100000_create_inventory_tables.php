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
        Schema::create('ingredients', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('unit')->comment('Every quantity is a whole number of this unit');
            $table->bigInteger('stock')->default(0)->comment('The sum of stock_movements. Below zero means that deliveries or counts are missing');
            $table->unsignedBigInteger('low_stock_level')->default(0);
            $table->unsignedBigInteger('cost_per_thousand')->default(0)->comment('Average cost of 1000 units, in the smallest currency unit');
            $table->timestamps();
        });

        Schema::create('ingredient_menu_item_variant', function (Blueprint $table) {
            $table->foreignId('menu_item_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->index()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('quantity')->comment('Used for one portion');
            $table->primary(['menu_item_variant_id', 'ingredient_id']);
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->index()->constrained()->restrictOnDelete();
            $table->string('status')->default('draft')->index();
            $table->string('note')->nullable();
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->index()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('quantity');
            $table->unsignedBigInteger('received')->default(0);
            $table->unsignedBigInteger('cost_per_thousand');
            $table->timestamps();
            $table->unique(['purchase_order_id', 'ingredient_id']);
        });

        // The stock ledger. Rows are only ever added.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ingredient_id')->constrained()->restrictOnDelete();
            $table->string('kind');
            $table->bigInteger('quantity')->comment('Negative when stock leaves');
            $table->bigInteger('balance')->comment('Stock after this movement');
            $table->unsignedBigInteger('cost_per_thousand');
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->timestamp('created_at')->index();
            $table->index(['ingredient_id', 'id']);
            // An order can take an ingredient once and give it back once.
            $table->unique(['order_id', 'ingredient_id', 'kind']);
        });

        DB::statement('ALTER TABLE ingredient_menu_item_variant ADD CONSTRAINT recipe_quantity_check CHECK (quantity > 0)');
        DB::statement('ALTER TABLE purchase_order_lines ADD CONSTRAINT purchase_order_lines_check CHECK (quantity > 0 AND received BETWEEN 0 AND quantity)');
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_check CHECK (quantity <> 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['stock_movements', 'purchase_order_lines', 'purchase_orders', 'suppliers', 'ingredient_menu_item_variant', 'ingredients'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
