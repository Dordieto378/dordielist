<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doujin_publishers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
        });
        DB::table('doujin_publishers')->insert([
            ['name' => 'FAKKU'], ['name' => 'Irodori Comics'], ['name' => 'J18'],
        ]);
        Schema::table('media', function (Blueprint $table) {
            $table->foreignId('doujin_publisher_id')->nullable()->constrained('doujin_publishers')->nullOnDelete();
        });
        Schema::create('doujin_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publisher_id')->constrained('doujin_publishers')->cascadeOnDelete();
            $table->string('name');
            $table->unique(['publisher_id', 'name']);
        });
        Schema::create('doujin_item_tag', function (Blueprint $table) {
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('doujin_tags')->cascadeOnDelete();
            $table->primary(['media_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doujin_item_tag');
        Schema::dropIfExists('doujin_tags');
        Schema::table('media', function (Blueprint $table) {
            $table->dropConstrainedForeignId('doujin_publisher_id');
        });
        Schema::dropIfExists('doujin_publishers');
    }
};
