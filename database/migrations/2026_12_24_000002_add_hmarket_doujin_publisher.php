<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('doujin_publishers')->insertOrIgnore(['name' => 'HMarket']);
    }

    public function down(): void
    {
        // Keep the publisher if someone has already assigned items or created tags.
        DB::table('doujin_publishers')->where('name', 'HMarket')
            ->whereNotIn('id', DB::table('media')->whereNotNull('doujin_publisher_id')->select('doujin_publisher_id'))
            ->whereNotIn('id', DB::table('doujin_tags')->select('publisher_id'))
            ->delete();
    }
};
