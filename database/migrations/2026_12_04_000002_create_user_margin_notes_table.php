<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_margin_notes')) {
            Schema::create('user_margin_notes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('target_type', 24); // WORK, TOPIC, SERIES_ENTRY
                $table->unsignedBigInteger('target_id');
                $table->text('quote_excerpt')->nullable();
                $table->text('note_body');
                $table->timestamps();

                $table->index(['user_id', 'target_type', 'target_id'], 'margin_notes_user_target_idx');
            });
        }
    }
};
