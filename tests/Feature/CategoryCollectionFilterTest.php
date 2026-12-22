<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class CategoryCollectionFilterTest extends TestCase
{
    use DatabaseTransactions;

    public function test_category_collection_filter_accepts_multiple_values(): void
    {
        $user = $this->manager();
        $first = Collection::create([
            'name' => 'First Filter '.Str::lower(Str::random(8)),
            'is_system' => false,
        ]);
        $second = Collection::create([
            'name' => 'Second Filter '.Str::lower(Str::random(8)),
            'is_system' => false,
        ]);

        $inBoth = $this->anime('CC Both '.Str::lower(Str::random(6)));
        $firstOnly = $this->anime('CC One '.Str::lower(Str::random(6)));
        $outside = $this->anime('CC Out '.Str::lower(Str::random(6)));

        $this->attachToCollection($first, $inBoth);
        $this->attachToCollection($second, $inBoth);
        $this->attachToCollection($first, $firstOnly);

        $this
            ->actingAs($user)
            ->get(route('category', [
                'category' => 'animes',
                'collection' => $first->id.','.$second->id,
            ]))
            ->assertOk()
            ->assertSee($inBoth->title_english)
            ->assertDontSee($firstOnly->title_english)
            ->assertDontSee($outside->title_english);
    }

    public function test_category_collection_blacklist_accepts_multiple_values(): void
    {
        $user = $this->manager();
        $scope = Collection::create([
            'name' => 'Blacklist Scope '.Str::lower(Str::random(8)),
            'is_system' => false,
        ]);
        $first = Collection::create([
            'name' => 'First Blacklist '.Str::lower(Str::random(8)),
            'is_system' => false,
        ]);
        $second = Collection::create([
            'name' => 'Second Blacklist '.Str::lower(Str::random(8)),
            'is_system' => false,
        ]);

        $visible = $this->anime('CB Show '.Str::lower(Str::random(6)));
        $hiddenByFirst = $this->anime('CB One '.Str::lower(Str::random(6)));
        $hiddenBySecond = $this->anime('CB Two '.Str::lower(Str::random(6)));

        $this->attachToCollection($scope, $visible);
        $this->attachToCollection($scope, $hiddenByFirst);
        $this->attachToCollection($scope, $hiddenBySecond);
        $this->attachToCollection($first, $hiddenByFirst);
        $this->attachToCollection($second, $hiddenBySecond);

        $this
            ->actingAs($user)
            ->get(route('category', [
                'category' => 'animes',
                'collection' => (string) $scope->id,
                'collection_blacklist' => $first->id.','.$second->id,
            ]))
            ->assertOk()
            ->assertSee($visible->title_english)
            ->assertDontSee($hiddenByFirst->title_english)
            ->assertDontSee($hiddenBySecond->title_english);
    }

    public function test_anilist_categories_can_filter_rewatching_and_rereading_entries(): void
    {
        $user = $this->manager();
        $rewatching = $this->anime('Rewatching '.Str::lower(Str::random(8)));
        $otherAnime = $this->anime('Planning '.Str::lower(Str::random(8)));
        $rewatching->update(['list_status' => 'REPEATING']);
        $otherAnime->update(['list_status' => 'PLANNING']);

        $rereading = Media::create([
            'type' => 'manga',
            'title_english' => 'Rereading '.Str::lower(Str::random(8)),
            'slug' => 'rereading-'.Str::lower(Str::random(12)),
            'list_status' => 'REPEATING',
        ]);

        $this->actingAs($user)
            ->get(route('category', [
                'category' => 'animes',
                'listFilter' => 'REPEATING',
            ]))
            ->assertOk()
            ->assertSee('Rewatching')
            ->assertSee($rewatching->title_english)
            ->assertDontSee($otherAnime->title_english);

        $this->actingAs($user)
            ->get(route('category', [
                'category' => 'mangas',
                'listFilter' => 'REPEATING',
            ]))
            ->assertOk()
            ->assertSee('Rereading')
            ->assertSee($rereading->title_english);
    }

    public function test_anilist_categories_can_filter_by_format(): void
    {
        $user = $this->manager();
        $ova = $this->anime('000 Format OVA '.Str::lower(Str::random(8)));
        $tv = $this->anime('000 Format TV '.Str::lower(Str::random(8)));
        $ova->update(['format' => 'OVA', 'source' => 'anilist']);
        $tv->update(['format' => 'TV', 'source' => 'anilist']);

        $this->actingAs($user)
            ->get(route('category', [
                'category' => 'animes',
                'format' => 'OVA',
            ]))
            ->assertOk()
            ->assertSee('FORMAT')
            ->assertSee($ova->title_english)
            ->assertDontSee($tv->title_english);
    }

    public function test_reading_categories_hide_format_and_ignore_old_format_filter_urls(): void
    {
        $this->actingAs($this->manager());

        foreach (['mangas' => 'manga', 'manhwas' => 'manhwa', 'light-novels' => 'light_novel'] as $category => $type) {
            $first = $this->anime('000 Read A '.Str::lower(Str::random(8)));
            $second = $this->anime('000 Read B '.Str::lower(Str::random(8)));
            $first->update(['type' => $type, 'format' => $type === 'light_novel' ? 'NOVEL' : 'MANGA']);
            $second->update(['type' => $type, 'format' => 'ONE_SHOT']);

            $this->get(route('category', ['category' => $category, 'format' => $first->format]))
                ->assertOk()
                ->assertDontSee('<select name="format"', false)
                ->assertViewHas('selectedFormat', '')
                ->assertViewHas('allFormats', [])
                ->assertSee($first->title_english)
                ->assertSee($second->title_english);
        }
    }

    public function test_remaining_anilist_info_formats_are_plain_text(): void
    {
        $this->actingAs($this->manager());

        foreach (['anime' => ['animes', 'OVA', 'OVA'], 'hentai' => ['hentais', 'TV', 'TV'], 'light_novel' => ['light-novels', 'NOVEL', 'Novel']] as $type => [$category, $format, $label]) {
            $media = $this->anime('Detail '.Str::lower(Str::random(8)));
            $media->update(['type' => $type, 'format' => $format, 'source' => 'anilist']);

            $this->get(route('media.show', ['id' => $media->id]))
                ->assertOk()
                ->assertSee('<div>Format</div>', false)
                ->assertSee('<div>'.$label.'</div>', false)
                ->assertDontSee(category_filter_url($category, 'format', $format), false);
        }
    }

    public function test_manga_and_manhwa_info_pages_do_not_show_a_format_row(): void
    {
        $this->actingAs($this->manager());

        foreach (['manga', 'manhwa'] as $type) {
            $media = $this->anime('Detail '.Str::lower(Str::random(8)));
            $media->update(['type' => $type, 'format' => 'MANGA', 'source' => 'anilist']);

            $this->get(route('media.show', ['id' => $media->id]))
                ->assertOk()
                ->assertDontSee('<div>Format</div>', false);
        }
    }

    public function test_anilist_movie_format_does_not_display_an_episode_count(): void
    {
        $user = $this->manager();
        $movie = $this->anime('Anime Movie '.Str::lower(Str::random(8)));
        $movie->update([
            'format' => 'MOVIE',
            'source' => 'anilist',
            'episodes_cnt' => 1,
        ]);

        $this->actingAs($user)
            ->get(route('media.show', ['id' => $movie->id]))
            ->assertOk()
            ->assertSeeText('Format')
            ->assertSeeText('Movie')
            ->assertDontSee('<div>Episodes</div>', false);
    }

    private function anime(string $title): Media
    {
        return Media::create([
            'type' => 'anime',
            'title_english' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(8)),
        ]);
    }

    private function attachToCollection(Collection $collection, Media $media): void
    {
        CollectionItem::create([
            'collection_id' => $collection->id,
            'item_type' => 'animes',
            'item_id' => $media->id,
            'title' => $media->title_english,
        ]);
    }

    private function manager(): User
    {
        $role = Role::where('role', 'Admin')->first()
            ?? Role::create(['role' => 'Admin']);

        return User::create([
            'username' => 'category-collection-filter-'.Str::lower(Str::random(10)),
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => 'password',
            'status' => 'active',
            'role_id' => $role->role_id,
        ]);
    }
}
