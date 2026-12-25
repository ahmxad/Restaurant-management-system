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
        Schema::create('add_on_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('min_selections')->default(0);
            $table->unsignedSmallInteger('max_selections')->nullable()->comment('Null means no limit');
            $table->timestamps();
        });

        Schema::create('add_on_group_menu_item', function (Blueprint $table) {
            $table->foreignId('add_on_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('menu_item_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['add_on_group_id', 'menu_item_id']);
        });

        DB::statement('ALTER TABLE add_on_groups ADD CONSTRAINT add_on_groups_selections_check CHECK (min_selections >= 0 AND (max_selections IS NULL OR max_selections >= GREATEST(min_selections, 1)))');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('add_on_group_menu_item');
        Schema::dropIfExists('add_on_groups');
    }
};
