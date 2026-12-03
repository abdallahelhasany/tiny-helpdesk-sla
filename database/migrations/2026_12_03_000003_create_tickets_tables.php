<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->string('subject', 200);
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sla_policy_id')->constrained('sla_policies');
            $table->string('priority', 20)->index();
            $table->string('status', 20)->default('open')->index();
            $table->unsignedInteger('response_target_minutes');
            $table->unsignedInteger('resolution_target_minutes');
            $table->dateTime('response_due_at')->nullable();
            $table->dateTime('resolution_due_at')->nullable();
            $table->dateTime('first_response_at')->nullable();
            $table->foreignId('first_responder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('response_elapsed_seconds')->nullable();
            $table->dateTime('resolution_started_at')->nullable();
            $table->unsignedInteger('resolution_consumed_seconds')->default(0);
            $table->dateTime('resolved_at')->nullable();
            $table->unsignedSmallInteger('reopened_count')->default(0);
            $table->dateTime('response_warned_at')->nullable();
            $table->dateTime('response_breached_at')->nullable();
            $table->dateTime('resolution_warned_at')->nullable();
            $table->dateTime('resolution_breached_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'priority']);
        });

        Schema::create('ticket_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
            $table->index(['ticket_id', 'created_at']);
        });

        Schema::create('ticket_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->string('detail', 255)->nullable();
            $table->timestamps();
            $table->index(['ticket_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('ticket_replies');
        Schema::dropIfExists('tickets');
    }
};
