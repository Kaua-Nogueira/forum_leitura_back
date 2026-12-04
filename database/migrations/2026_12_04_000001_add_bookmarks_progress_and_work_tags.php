<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_bookmarks')) {
            Schema::create('user_bookmarks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('target_type', 24); // WORK, TOPIC, SERIES
                $table->unsignedBigInteger('target_id');
                $table->timestamps();

                $table->unique(['user_id', 'target_type', 'target_id'], 'user_bookmarks_unique');
                $table->index(['user_id', 'created_at']);
            });
        }

        if (!Schema::hasTable('series_entry_reads')) {
            Schema::create('series_entry_reads', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('series_id')->constrained('reading_series')->cascadeOnDelete();
                $table->foreignId('series_entry_id')->constrained('series_entries')->cascadeOnDelete();
                $table->timestamp('read_at')->useCurrent();
                $table->timestamps();

                $table->unique(['user_id', 'series_entry_id'], 'series_entry_reads_unique');
                $table->index(['user_id', 'series_id']);
            });
        }

        if (Schema::hasTable('works')) {
            Schema::table('works', function (Blueprint $table) {
                if (!Schema::hasColumn('works', 'tags')) {
                    $table->json('tags')->nullable();
                }
                $table->longText('cover_url')->nullable()->change();
            });
        }
    }
};
