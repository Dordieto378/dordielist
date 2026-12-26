<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\ChapterPage;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsStatsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_stats_requires_signing_in(): void
    {
        $this->get(route('settings.stats'))->assertRedirect(route('login'));
    }

    public function test_stats_counts_all_items_and_links_to_the_corresponding_category_lists(): void
    {
        $this->actingAs($this->user());
        $this->media('manga', 'PAUSED');
        $this->media('manga', 'PAUSED');
        $this->media('manga', 'COMPLETED');
        $this->media('manga', null);
        $this->media('vn', 'STALLED');
        $this->media('movie', 'COMPLETED');
        $this->media('doujin', null);

        $response = $this->get(route('settings.stats'))->assertOk()->assertViewIs('settings.stats')
            ->assertSee('Stats')->assertSee('Completed')->assertSee('Paused')
            ->assertSee('Finished')->assertSee('Stalled')->assertSee('Unlisted')
            ->assertSee(route('category', ['category' => 'mangas', 'listFilter' => 'PAUSED']))
            ->assertSee(route('category', ['category' => 'visual-novel', 'list_filter' => 'stalled']));
        $categories = $response->viewData('categories');
        $this->assertCount(8, $categories);
        $this->assertSame(Media::count(), $response->viewData('totalItems'));
        foreach ($categories as $type => $category) {
            $this->assertSame(Media::where('type', $type)->count(), $category['total']);
        }
        $this->assertSame(Media::where('type', 'manga')->where('list_status', 'PAUSED')->count(), $categories['manga']['lists']['PAUSED']['count']);
        $this->assertSame(Media::where('type', 'manga')->where('list_status', 'COMPLETED')->count(), $categories['manga']['lists']['COMPLETED']['count']);
        $this->assertSame(Media::where('type', 'vn')->where('list_status', 'STALLED')->count(), $categories['vn']['lists']['STALLED']['count']);
        $this->assertArrayNotHasKey('', $categories['doujin']['lists']);
        $planned = Media::where('type', 'doujin')->where(fn ($query) =>
            $query->where('list_status', 'PLANNING')->orWhereNull('list_status')->orWhereRaw("TRIM(list_status) = ''"))->count();
        $this->assertSame($planned, $categories['doujin']['lists']['PLANNING']['count']);
    }

    public function test_stats_link_is_in_settings_and_viewers_can_read_the_stats(): void
    {
        $this->actingAs($this->user('Viewer'));
        $this->get(route('settings.profile.edit'))->assertOk()->assertSee(route('settings.stats'));
        $this->get(route('settings.stats'))->assertOk()->assertSee('Stats');
    }

    public function test_stats_refreshes_after_a_list_change(): void
    {
        $this->actingAs($this->user());
        $media = $this->media('light_novel', 'PAUSED');
        $before = $this->get(route('settings.stats'))->assertOk()->viewData('categories')['light_novel'];
        $media->update(['list_status' => 'COMPLETED']);
        $after = $this->get(route('settings.stats'))->assertOk()->viewData('categories')['light_novel'];

        $this->assertSame($before['total'], $after['total']);
        $this->assertSame($before['lists']['PAUSED']['count'] - 1, $after['lists']['PAUSED']['count']);
        $this->assertSame($before['lists']['COMPLETED']['count'] + 1, $after['lists']['COMPLETED']['count']);
    }

    public function test_content_totals_sum_metadata_and_count_uploaded_doujin_chapters_and_pages_once(): void
    {
        $this->actingAs($this->user());
        $before = $this->get(route('settings.stats'))->assertOk()->viewData('categories');
        $this->media('anime', 'PAUSED', ['episodes_cnt' => 12]);
        $this->media('anime', 'PAUSED', ['episodes_cnt' => 24]);
        $this->media('manga', 'COMPLETED', ['volumes_cnt' => 5, 'chapters_cnt' => 50]);
        $this->media('light_novel', 'PLANNING', ['volumes_cnt' => 4]);
        $this->media('manhwa', 'CURRENT', ['chapters_cnt' => 25]);
        $this->media('hentai', 'COMPLETED', ['episodes_cnt' => 2]);
        $this->media('vn', 'FINISHED', ['chapters_cnt' => 999]);
        $this->media('movie', 'COMPLETED', ['episodes_cnt' => 999]);
        $doujin = $this->media('doujin', null, ['chapters_cnt' => 999]);
        foreach ([1 => 2, 2 => 1, 3 => 0] as $number => $pages) {
            $chapter = Chapter::create([
                'item_type' => 'doujin', 'item_id' => $doujin->id, 'media_fk' => $doujin->id,
                'chapter_number' => $number, 'chapter_title' => 'Stats '.$number,
            ]);
            for ($page = 1; $page <= $pages; $page++) {
                ChapterPage::create([
                    'chapter_id' => $chapter->id, 'page_number' => $page,
                    'file_path' => 'stats-fixture/'.$chapter->id.'/'.$page.'.jpg',
                ]);
            }
        }

        $response = $this->get(route('settings.stats'))->assertOk();
        $after = $response->viewData('categories');
        foreach ([
            ['anime', 'PAUSED', 'episodes', 36],
            ['manga', 'COMPLETED', 'volumes', 5],
            ['manga', 'COMPLETED', 'chapters', 50],
            ['light_novel', 'PLANNING', 'volumes', 4],
            ['manhwa', 'CURRENT', 'chapters', 25],
            ['hentai', 'COMPLETED', 'episodes', 2],
            ['doujin', 'PLANNING', 'chapters', 3],
            ['doujin', 'PLANNING', 'pages', 3],
        ] as [$type, $status, $unit, $increase]) {
            $this->assertSame($before[$type]['content'][$unit]['total'] + $increase, $after[$type]['content'][$unit]['total']);
            $this->assertSame($before[$type]['lists'][$status]['content'][$unit]['total'] + $increase, $after[$type]['lists'][$status]['content'][$unit]['total']);
        }
        foreach (['vn', 'movie'] as $type) {
            $this->assertSame([], $after[$type]['content']);
            $document = new \DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML($response->getContent(), LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpath = new \DOMXPath($document);
            $this->assertCount(0, $xpath->query('//section[@aria-labelledby="stats-'.$type.'"]//*[@data-stats-content]'));
        }
    }

    private function user(string $roleName = 'Admin'): User
    {
        $role = Role::where('role', $roleName)->first() ?? Role::create(['role' => $roleName]);

        return User::create([
            'username' => 'stats-'.Str::lower(Str::random(10)),
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => 'password', 'status' => 'active', 'role_id' => $role->role_id,
        ]);
    }

    private function media(string $type, ?string $status, array $attributes = []): Media
    {
        return Media::create(array_merge([
            'type' => $type, 'list_status' => $status, 'media_status' => 'RELEASING',
            'title_english' => 'Stats Fixture', 'slug' => 'stats-'.Str::lower(Str::random(12)),
        ], $attributes));
    }
}
