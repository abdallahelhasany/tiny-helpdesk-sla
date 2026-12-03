<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sla_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('timezone', 64)->default('UTC');
            $table->json('business_days');
            $table->string('day_start', 5)->default('09:00');
            $table->string('day_end', 5)->default('17:00');
            $table->unsignedTinyInteger('warning_percent')->default(80);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('sla_policy_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sla_policy_id')->constrained()->cascadeOnDelete();
            $table->string('priority', 20);
            $table->unsignedInteger('response_minutes');
            $table->unsignedInteger('resolution_minutes');
            $table->timestamps();
            $table->unique(['sla_policy_id', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sla_policy_targets');
        Schema::dropIfExists('sla_policies');
    }
};
