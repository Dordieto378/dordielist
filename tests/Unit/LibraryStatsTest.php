<?php

namespace Tests\Unit;

use App\Support\LibraryStats;
use PHPUnit\Framework\TestCase;

class LibraryStatsTest extends TestCase
{
    public function test_empty_library_keeps_every_category_and_its_lists_with_zero_counts(): void
    {
        $categories = LibraryStats::summarize([]);

        $this->assertSame(['anime', 'manga', 'manhwa', 'light_novel', 'hentai', 'doujin', 'vn', 'movie'], array_keys($categories));
        foreach ($categories as $category) {
            $this->assertSame(0, $category['total']);
            $this->assertNotEmpty($category['lists']);
            foreach ($category['lists'] as $list) {
                $this->assertSame(0, $list['count']);
            }
        }
        $this->assertSame('Watching', $categories['anime']['lists']['CURRENT']['label']);
        $this->assertSame('Reading', $categories['manga']['lists']['CURRENT']['label']);
        $this->assertSame('Finished', $categories['vn']['lists']['FINISHED']['label']);
    }

    public function test_category_list_counts_use_list_status_rather_than_the_release_status(): void
    {
        $categories = LibraryStats::summarize([
            $this->groupCount('anime', 'COMPLETED', 12),
            $this->groupCount('anime', 'PAUSED', 3),
            $this->groupCount('manga', 'CURRENT', 2),
            $this->groupCount('manga', 'REPEATING', 4),
            $this->groupCount('vn', 'FINISHED', 9),
            $this->groupCount('vn', 'STALLED', 1),
            $this->groupCount('vn', 'WISHLIST', 8),
        ]);

        $this->assertSame(12, $categories['anime']['lists']['COMPLETED']['count']);
        $this->assertSame(3, $categories['anime']['lists']['PAUSED']['count']);
        $this->assertSame(15, $categories['anime']['total']);
        $this->assertSame(6, $categories['manga']['total']);
        $this->assertSame('Rereading', $categories['manga']['lists']['REPEATING']['label']);
        $this->assertSame(9, $categories['vn']['lists']['FINISHED']['count']);
        $this->assertSame('STALLED', $categories['vn']['lists']['STALLED']['filter']);
        $this->assertSame(18, $categories['vn']['total']);
    }

    public function test_unlisted_and_unrecognized_statuses_stay_in_the_category_totals(): void
    {
        $categories = LibraryStats::summarize([
            $this->groupCount('doujin', null, 5),
            $this->groupCount('vn', null, 3),
            $this->groupCount('vn', '', 2),
            $this->groupCount('manga', 'CUSTOM_LIST', 4),
            $this->groupCount('anime', ' completed ', 2),
            $this->groupCount('anime', 'COMPLETED', 3),
        ]);

        $this->assertSame(5, $categories['doujin']['lists']['']['count']);
        $this->assertSame(5, $categories['vn']['lists']['']['count']);
        $this->assertNull($categories['vn']['lists']['']['filter']);
        $this->assertSame(4, $categories['manga']['lists']['CUSTOM_LIST']['count']);
        $this->assertSame('Custom List', $categories['manga']['lists']['CUSTOM_LIST']['label']);
        $this->assertSame(5, $categories['anime']['lists']['COMPLETED']['count']);
        foreach ($categories as $category) {
            $this->assertSame($category['total'], array_sum(array_column($category['lists'], 'count')));
        }
    }

    public function test_content_totals_are_split_by_list_and_exclude_visual_novels_and_movies(): void
    {
        $categories = LibraryStats::summarize([
            (object) ['type' => 'anime', 'list_status' => 'COMPLETED', 'total' => 2, 'episodes_total' => 24],
            (object) ['type' => 'anime', 'list_status' => 'PAUSED', 'total' => 1, 'episodes_total' => 12],
            (object) ['type' => 'hentai', 'list_status' => 'COMPLETED', 'total' => 1, 'episodes_total' => 3],
            (object) ['type' => 'manga', 'list_status' => 'COMPLETED', 'total' => 3, 'volumes_total' => 8, 'chapters_total' => 60],
            (object) ['type' => 'manga', 'list_status' => 'PAUSED', 'total' => 1, 'volumes_total' => 2, 'chapters_total' => 12],
            (object) ['type' => 'manhwa', 'list_status' => 'CURRENT', 'total' => 1, 'chapters_total' => 80],
            (object) ['type' => 'light_novel', 'list_status' => 'PLANNING', 'total' => 1, 'volumes_total' => 4, 'chapters_total' => null],
            (object) ['type' => 'doujin', 'list_status' => null, 'total' => 2, 'chapters_total' => 999],
            (object) ['type' => 'vn', 'list_status' => 'FINISHED', 'total' => 1, 'chapters_total' => 999],
            (object) ['type' => 'movie', 'list_status' => 'COMPLETED', 'total' => 1, 'episodes_total' => 999],
        ], [
            (object) ['type' => 'doujin', 'list_status' => null, 'chapters_total' => 3, 'pages_total' => 60],
        ]);

        $this->assertSame(36, $categories['anime']['content']['episodes']['total']);
        $this->assertSame(24, $categories['anime']['lists']['COMPLETED']['content']['episodes']['total']);
        $this->assertSame(12, $categories['anime']['lists']['PAUSED']['content']['episodes']['total']);
        $this->assertSame(3, $categories['hentai']['content']['episodes']['total']);
        $this->assertSame(10, $categories['manga']['content']['volumes']['total']);
        $this->assertSame(72, $categories['manga']['content']['chapters']['total']);
        $this->assertSame(2, $categories['manga']['lists']['PAUSED']['content']['volumes']['total']);
        $this->assertSame(80, $categories['manhwa']['content']['chapters']['total']);
        $this->assertSame(4, $categories['light_novel']['content']['volumes']['total']);
        $this->assertFalse($categories['light_novel']['content']['chapters']['known']);
        $this->assertSame(3, $categories['doujin']['content']['chapters']['total']);
        $this->assertSame(60, $categories['doujin']['lists']['']['content']['pages']['total']);
        foreach (['vn', 'movie'] as $type) {
            $this->assertSame([], $categories[$type]['content']);
            foreach ($categories[$type]['lists'] as $list) {
                $this->assertSame([], $list['content']);
            }
        }
    }

    private function groupCount(string $type, ?string $status, int $total): object
    {
        return (object) ['type' => $type, 'list_status' => $status, 'total' => (string) $total];
    }
}
