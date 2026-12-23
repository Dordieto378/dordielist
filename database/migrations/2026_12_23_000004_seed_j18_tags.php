<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TAGS = [
        'Aggressive Sex', 'Anal', 'BBM', 'BSS', 'Big Breasts', 'Blowjob', 'Bondage', 'Cheating',
        'Creampie', 'Crossdressing', 'Cunnilingus', 'Dark Skin', 'Defloration', 'Demon Girl', 'Doll Joints', 'Elf',
        'Exhibitionism', 'Family', 'Femdom', 'Footjob', 'Full Color', 'Furry', 'Futanari', 'Gender Bender',
        'Group', 'Gyaru', 'Gym Uniform', 'Kemonomimi', 'Lactation', 'Maid Uniform', 'Mind Control', 'Mindbreak',
        'Monster Girl', 'Muscle', 'Netorare', 'Ninja Outfit', 'Non-H', 'Nun Outfit', 'Nurse Outfit', 'Old Man',
        'Pay To Play', 'Petite', 'Pregnant', 'Rimjob', 'School Uniform', 'Small Breasts', 'Solo Action', 'Swimsuit',
        'Tanlines', 'Tentacles', 'Titjob', 'Toys', 'Urination', 'Yaoi',
    ];

    public function up(): void
    {
        $publisher = DB::table('doujin_publishers')->where('name', 'J18')->firstOrFail();

        DB::table('doujin_tags')->insertOrIgnore(array_map(
            fn (string $name) => ['publisher_id' => $publisher->id, 'name' => $name],
            self::TAGS,
        ));
    }

    public function down(): void
    {
        $publisherId = DB::table('doujin_publishers')->where('name', 'J18')->value('id');

        // Keep tags that have been assigned to a doujin.
        DB::table('doujin_tags')->where('publisher_id', $publisherId)
            ->whereIn('name', self::TAGS)
            ->whereNotIn('id', DB::table('doujin_item_tag')->select('tag_id'))
            ->delete();
    }
};
