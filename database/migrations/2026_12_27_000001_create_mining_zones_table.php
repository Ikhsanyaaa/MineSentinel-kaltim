<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mining_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->enum('category', ['open_pit', 'reclamation', 'void_water', 'disposal']);
            $table->decimal('area_hectares', 10, 2);
            $table->enum('compliance_status', ['compliant', 'warning', 'critical']);
            $table->json('geometry');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mining_zones');
    }
};
