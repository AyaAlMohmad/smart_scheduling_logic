<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('study_sessions', function (Blueprint $table) {
            //
            $table->unsignedInteger('focus_minutes')->default(0);
        });
        Schema::table('pomodoro_sessions', function (Blueprint $table) {
            $table->foreignId('study_session_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('cycle_id')->nullable()->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('pomodoro_sessions', function (Blueprint $table) {
            //
            $table->dropConstrainedForeignId('study_session_id');
            $table->dropUnique(['cycle_id']);
            $table->dropColumn('cycle_id');
        });
        Schema::table('study_sessions', function (Blueprint $table) {
            $table->dropColumn('focus_minutes');
        });
    }
};
