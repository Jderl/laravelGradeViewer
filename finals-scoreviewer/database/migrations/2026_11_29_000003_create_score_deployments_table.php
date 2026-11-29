<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('score_deployments', function (Blueprint $table): void {
            $table->char('digest', 64)->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('score_deployments');
    }
};
