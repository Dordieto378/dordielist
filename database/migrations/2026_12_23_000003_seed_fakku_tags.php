<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TAGS = [
        'Ahegao', 'Anal', 'Apron', 'Armpit Fetish', 'Bathhouse', 'BDSM', 'Beach', 'Beauty Mark',
        'Big Areolae', 'Big Dick', 'Biting', 'Blindfold', 'Bloomers', 'Blowjob', 'Body Swap', 'Body Writing',
        'Bondage', 'Booty', 'Breast Sucking', 'BSS', 'Bukkake', 'Bun Hair', 'Bunny Girl', 'Busty',
        'Catgirl', 'CG Set', 'Cheating', 'Cheerleader', 'Christmas', 'Chubby', 'Co-Workers', 'Comedy',
        'Condom', 'Cosplay', 'Creampie', 'Crossdressing', 'Crotch Tattoo', 'Cunnilingus', 'Curly Hair', 'Dark Skin',
        'Deepthroat', 'Deity', 'Delinquent', 'Demon', 'DILF', 'Doctor', 'Double Penetration',
        'Ecchi', 'Edited', 'Elf', 'Exhibitionism', 'Eyebrows', 'Eyepatch', 'Face Mask', 'Facesitting',
        'Facial', 'Fangs', 'Fantasy', 'Females Only', 'Femboy', 'Femdom', 'FFFM Foursome', 'FFM Threesome',
        'Filming', 'Fingering', 'First Time', 'Fishnets', 'Fivesome Plus', 'Footjob', 'Foreigner', 'Fox Girl',
        'Freckles', 'Free', 'Full Color', 'Futanari', 'Game', 'Genderbend', 'Glasses', 'Group',
        'Gyaru', 'Hairy Armpit', 'Handjob', 'Harem', 'Headphones', 'Heart Pupils', 'Historical',
        'Horns', 'Horror', 'Hot Spring', 'Housewife', 'Huge Boobs', 'Humiliation', 'Idol', 'Illustration',
        'Impregnation', 'Interview', 'Inverted Nipples', 'Isekai', 'Kemonomimi', 'Kimono', 'Kuudere', 'Lactation',
        'Leg Lock', 'Light Hair', 'Lingerie', 'Lotion Play', 'Love Hotel', 'Love Potion', 'Magical Girl', 'Maid',
        'Males Only', 'Masturbation', 'Mating Press', 'Miko', 'MILF', 'MMF Threesome', 'MMMF Foursome', 'Monster Girl',
        'Mosaics', 'Muscles', 'Netorare', 'Netorase', 'Netori', 'Newhalf', 'Ninja', 'No Sex',
        'Non-H', 'Nun', 'Nurse', 'Office Lady', 'Ojousama', 'Oni', 'Orgasm Denial', 'Orgy',
        'Osananajimi', 'Outdoors', 'Over-Eye Bangs', 'Paizuri', 'Pantyhose', 'Patch', 'Pegging',
        'Petite', 'Piercing', 'Ponytail', 'Pool', 'Pregnant', 'Pubic Hair', 'Qipao', 'Rimjob',
        'Robot', 'Sci-Fi', 'Scientist', 'Semi-Color', 'Shark Teeth', 'Shimapan', 'Short Hair', 'Shortstack',
        'Sixty-Nine', 'Slice of Life', 'Smell Fetish', 'Socks', 'Spanking', 'Spats', 'Spirit', 'Sportswear',
        'Spread', 'Squirting', 'Stockings', 'Story Arc', 'Succubus', 'Swallowing', 'Swimsuit', 'Swinging',
        'Tall Girl', 'Tanlines', 'Tattoo', 'Teacher', 'Tentacles', 'Thigh Job', 'Tomboy', 'Toys', 'Trans',
        'Tsundere', 'Twintails', 'Ugly Bastard', 'University', 'Vanilla', 'Very Long Hair', 'Voyeurism', 'Vtuber',
        'Waitress', 'Webtoon', 'Western', 'Witch', 'Wrestling', 'X-ray', 'Yandere', 'Yaoi',
        'Yuri', 'zombies',
    ];

    public function up(): void
    {
        $publisher = DB::table('doujin_publishers')->where('name', 'FAKKU')->firstOrFail();

        DB::table('doujin_tags')->insertOrIgnore(array_map(
            fn (string $name) => ['publisher_id' => $publisher->id, 'name' => $name],
            self::TAGS,
        ));
    }

    public function down(): void
    {
        $publisherId = DB::table('doujin_publishers')->where('name', 'FAKKU')->value('id');

        // Keep tags that have been assigned to a doujin.
        DB::table('doujin_tags')->where('publisher_id', $publisherId)
            ->whereIn('name', self::TAGS)
            ->whereNotIn('id', DB::table('doujin_item_tag')->select('tag_id'))
            ->delete();
    }
};
