<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manager_chat_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('thread_id', 64)->nullable()->index();
            $table->string('thread_title', 160)->nullable();
            $table->text('message_text');
            $table->string('intent', 64)->nullable();
            $table->json('tool_steps')->nullable();
            $table->json('execution_result')->nullable();
            $table->text('reply_text');
            $table->string('status', 32)->default('completed');
            $table->unsignedInteger('execution_ms')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'thread_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manager_chat_sessions');
    }
};
