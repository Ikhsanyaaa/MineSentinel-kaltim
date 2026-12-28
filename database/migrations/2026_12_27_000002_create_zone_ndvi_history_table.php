<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zone_ndvi_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained('mining_zones')->cascadeOnDelete();
            $table->smallInteger('year')->default(2026);
            $table->tinyInteger('month');
            $table->decimal('ndvi_score', 4, 2);
            $table->string('vegetation_status', 30);
            $table->date('recorded_at');
            $table->timestamps();

            $table->unique(['zone_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zone_ndvi_history');
    }
};
