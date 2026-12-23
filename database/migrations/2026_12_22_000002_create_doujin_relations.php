<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doujin_relations', function (Blueprint $table) {
            $table->foreignId('prequel_id')->constrained('media')->cascadeOnDelete();
            $table->foreignId('sequel_id')->constrained('media')->cascadeOnDelete();
            $table->primary(['prequel_id', 'sequel_id']);
            $table->index('sequel_id');
        });

        $entries = DB::table('media')->where('type', 'doujin')->whereNotNull('doujin_series_id')
            ->orderBy('doujin_series_id')->orderBy('doujin_sequence')->orderBy('id')
            ->get(['id', 'doujin_series_id']);
        $previous = null;
        $relations = [];
        foreach ($entries as $entry) {
            if ($previous && $previous->doujin_series_id === $entry->doujin_series_id) {
                $relations[] = ['prequel_id' => $previous->id, 'sequel_id' => $entry->id];
            }
            $previous = $entry;
        }
        if ($relations !== []) {
            DB::table('doujin_relations')->insert($relations);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('doujin_relations');
    }
};
