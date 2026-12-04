<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reading_series')) {
            Schema::table('reading_series', function (Blueprint $table) {
                $table->longText('cover_url')->nullable()->change();
            });
        }
    }
};
