<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doujin_series', function (Blueprint $table) {
            $table->id();
            $table->string('title');
        });

        Schema::table('media', function (Blueprint $table) {
            $table->foreignId('doujin_series_id')->nullable()->constrained('doujin_series')->nullOnDelete();
            $table->decimal('doujin_sequence', 8, 2)->nullable();
            $table->index(['doujin_series_id', 'doujin_sequence']);
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropForeign(['doujin_series_id']);
            $table->dropIndex(['doujin_series_id', 'doujin_sequence']);
            $table->dropColumn(['doujin_series_id', 'doujin_sequence']);
        });
        Schema::dropIfExists('doujin_series');
    }
};
