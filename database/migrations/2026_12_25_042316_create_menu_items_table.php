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
        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('menu_category_id')->index()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedTinyInteger('spice_level')->nullable();
            $table->unsignedSmallInteger('preparation_minutes')->nullable();
            $table->jsonb('dietary_labels')->default('[]');
            $table->jsonb('allergens')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_sold_out')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        DB::statement('ALTER TABLE menu_items ADD CONSTRAINT menu_items_spice_level_check CHECK (spice_level BETWEEN 1 AND 3)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
