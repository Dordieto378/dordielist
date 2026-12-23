<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TAGS = [
        'Ahegao', 'Anal', 'Art Book', 'Big Breasts', 'Big Dick', 'BL', 'Blowjob', 'Body Swap',
        'Bondage', 'BSS', 'Bukkake', 'CG Set', 'Cheating', 'Chikan', 'Childhood Friends', 'Color',
        'Comedy', 'Compilation', 'Condom', 'Cosplay', 'Costume', 'Creampie', 'Crossdressing / Otokonoko', 'Cunnilingus',
        'Dark Skin', 'Double Penetration', 'Ecchi', 'Elf', 'Exhibitionism', 'Facesitting', 'Fantasy', 'Femboy',
        'Femdom', 'Feminization', 'Filming', 'Fingering', 'Footjob', 'Futanari', 'Gay', 'Genderbend',
        'Glasses', 'Group', 'Gyaru', 'Handjob', 'Harem', 'Heart Pupils', 'Hot Springs', 'Housewife',
        'Humiliation', 'Impregnation', 'Isekai', 'Lactation', 'Lesbian', 'Lingerie', 'Masturbation', 'MILF',
        'Monster Girl', 'Muscles', 'Netorase', 'Netori', 'No Sex', 'Non Human', 'NTR', 'Office Lady',
        'Older Woman', 'Oneesan', 'Oni', 'Orgasm Denial', 'Outdoor', 'Paizuri', 'Pegging', 'Ponytail',
        'Pregnant', 'Pubic Hair', 'Rimjob', 'Romance-centric', 'Sci-Fi', 'Slice of Life', 'Socks', 'Squirting',
        'Stockings', 'Succubus', 'Swimsuit', 'Swinging', 'Tanlines', 'Thicc', 'Threesome', 'Tomboy',
        'Toys', 'Tsundere', 'Twintails', 'Ugly Bastard', 'Vanilla', 'Voyeurism', 'Yandere', 'Yuri',
    ];

    public function up(): void
    {
        $publisher = DB::table('doujin_publishers')->where('name', 'Irodori Comics')->firstOrFail();

        DB::table('doujin_tags')->insertOrIgnore(array_map(
            fn (string $name) => ['publisher_id' => $publisher->id, 'name' => $name],
            self::TAGS,
        ));
    }

    public function down(): void
    {
        $publisherId = DB::table('doujin_publishers')->where('name', 'Irodori Comics')->value('id');

        // Keep tags that have been assigned to a doujin.
        DB::table('doujin_tags')->where('publisher_id', $publisherId)
            ->whereIn('name', self::TAGS)
            ->whereNotIn('id', DB::table('doujin_item_tag')->select('tag_id'))
            ->delete();
    }
};
