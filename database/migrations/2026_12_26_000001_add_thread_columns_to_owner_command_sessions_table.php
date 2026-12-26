<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('owner_command_sessions', function (Blueprint $table): void {
            $table->string('thread_id', 64)->nullable()->after('owner_id')->index();
            $table->string('thread_title', 140)->nullable()->after('thread_id');
        });
    }

    public function down(): void
    {
        Schema::table('owner_command_sessions', function (Blueprint $table): void {
            $table->dropColumn(['thread_id', 'thread_title']);
        });
    }
};
