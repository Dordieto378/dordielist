<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\ChapterPage;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\DoujinAuthor;
use App\Models\Favorite;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use App\Support\InfoPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaImageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('WebP support is required for generating previews.');
        }

        config(['filesystems.default' => 'public', 'cache.stores.file.driver' => 'array']);
        Storage::fake('public');
        Http::preventStrayRequests();
        $this->actingAs(User::create([
            'username' => 'media-image-'.Str::random(10), 'email' => Str::random(12).'@example.test',
            'status' => 'active', 'password' => 'password',
            'role_id' => Role::firstOrCreate(['role' => 'Admin'])->role_id,
        ]));
    }

    public function test_local_cover_previews_are_shared_by_browse_pages_collections_and_search(): void
    {
        $title = 'Cover Test '.Str::random(10);
        $path = 'doujin/Example & Sample/1.png';
        Storage::put($path, $this->png());
        $preview = InfoPreview::forPath($path);
        $media = Media::create([
            'type' => 'doujin', 'title_english' => $title, 'slug' => Str::slug($title), 'cover_url' => $path,
        ]);
        $author = DoujinAuthor::create(['name' => $title, 'slug' => Str::slug($title)]);
        $media->doujinAuthors()->attach($author);
        $chapter = Chapter::create([
            'item_type' => 'doujin', 'item_id' => $media->id, 'media_fk' => $media->id,
            'chapter_number' => 1, 'chapter_title' => 'One',
        ]);
        ChapterPage::insert(['chapter_id' => $chapter->id, 'page_number' => 1, 'file_path' => $path]);
        $collection = Collection::create(['name' => $title, 'is_system' => false]);
        CollectionItem::create([
            'collection_id' => $collection->id, 'item_type' => 'doujins', 'item_id' => $media->id, 'title' => $title,
        ]);
        $favorites = Collection::firstOrCreate(['name' => 'Favorites'], ['is_system' => true]);
        Favorite::create(['favoritable_type' => 'doujins', 'favoritable_id' => $media->id, 'title' => $title]);

        $pages = [
            route('category', ['category' => 'doujins', 'collection' => $collection->id]) => 1,
            route('collection.index') => 2,
            route('collection.show', $collection) => 1,
            route('collection.show', $favorites) => 1,
            route('metadata.show', ['doujins', 'author', 'name' => $title]) => 3,
        ];
        foreach ($pages as $url => $count) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame($count, substr_count($html, e($preview->srcset())), $url);
        }
        $this->getJson(route('search.index', ['q' => $title]))->assertOk()
            ->assertJsonPath('0.coverImage.srcset', $preview->srcset(small: true));
        $this->assertSame($preview->srcset(), InfoPreview::forImage($preview->originalUrl())->srcset());
    }

    public function test_home_carousel_wishlist_grid_and_list_use_responsive_images(): void
    {
        $url = 'https://t.vndb.org/cv/12/123412.jpg';
        $item = [
            'type' => 'VN', 'id' => 10, 'title' => ['english' => 'Example'],
            'coverImage' => ['extraLarge' => $url], 'tags' => [],
        ];
        $html = view('home', [
            'paginatedMedia' => new LengthAwarePaginator([$item], 1, 24),
            'dropped' => [$item], 'highestRated4' => [$item], 'selectedView' => 'list',
        ])->render();
        $this->assertSame(4, substr_count($html, e(InfoPreview::forImage($url)->srcset())));
        $this->assertSame(2, substr_count($html, 'sizes="auto, 256px"'));
        $this->assertSame(2, substr_count($html, 'sizes="auto, 302px"'));
    }

    public function test_provider_covers_are_resized_on_demand_and_cached_across_pages(): void
    {
        $urls = [
            'anime' => 'https://s4.anilist.co/file/anilistcdn/media/anime/cover/large/bx123-abc.png',
            'movie' => 'https://image.tmdb.org/t/p/original/Example.jpg',
            'vn' => 'https://t.vndb.org/cv/01/1001.jpg',
        ];
        $bytes = $this->png();
        Http::fake(array_fill_keys($urls, fn () => Http::response($bytes)));
        foreach ($urls as $type => $url) {
            $media = Media::create([
                'type' => $type, 'title_english' => 'Example', 'slug' => Str::random(12), 'cover_url' => $url,
            ]);
            $route = ['anime' => 'media.show', 'movie' => 'movies.show', 'vn' => 'vn.show'][$type];
            $html = $this->get(route($route, $media->id))->assertOk()->getContent();
            $this->assertStringContainsString(e(InfoPreview::forImage($url)->srcset()), $html);
        }
        Http::assertNothingSent();
        foreach ($urls as $url) {
            $preview = InfoPreview::forImage($url);
            $small = explode(' ', $preview->srcset(small: true))[0];
            $image = $this->get($small)->assertOk()->assertHeader('Content-Type', 'image/webp')->getContent();
            $this->assertSame([96, 144], array_slice(getimagesizefromstring($image), 0, 2));
            $this->assertSame($image, $this->get($small)->assertOk()->getContent());
            $this->get($small.'&changed=1')->assertForbidden();
        }
        Http::assertSentCount(3);
    }

    public function test_notifications_use_small_cover_images_and_leave_other_images_alone(): void
    {
        $cover = 'https://s4.anilist.co/file/anilistcdn/media/manga/cover/medium/bx123-abc.png';
        $avatar = 'https://example.test/avatar.jpg';
        $html = view('notifications.index', [
            'notifications' => collect([$cover, $avatar])->map(fn ($url) => new \App\Models\AnilistNotification(['image_url' => $url])),
            'visibleUnreadNotificationIds' => [], 'hasMore' => false,
        ])->render();
        $this->assertStringContainsString(e(InfoPreview::forImage($cover)->srcset(small: true)), $html);
        $this->assertSame(1, substr_count($html, 'sizes="74px"'));
        $this->assertStringContainsString('src="'.$avatar.'"', $html);
    }

    public function test_warming_cover_sizes_downloads_once_and_populates_the_served_cache(): void
    {
        $url = 'https://image.tmdb.org/t/p/original/Warm.png';
        Http::fake([$url => Http::response($this->png())]);
        $preview = InfoPreview::forImage($url);

        $this->assertSame(
            ['cached'=>0, 'generated'=>5, 'original'=>0, 'unavailable'=>0],
            $preview->warm(InfoPreview::WIDTHS)
        );
        $this->assertSame(
            ['cached'=>5, 'generated'=>0, 'original'=>0, 'unavailable'=>0],
            $preview->warm(InfoPreview::WIDTHS)
        );

        foreach (explode(', ', $preview->srcset()) as $candidate) {
            [$route, $descriptor] = explode(' ', $candidate);
            $width = min(480, (int) $descriptor);
            $image = $this->get($route)->assertOk()->getContent();
            $this->assertSame([$width, (int) ($width * 1.5)], array_slice(getimagesizefromstring($image), 0, 2));
        }
        Http::assertSentCount(1);
    }

    public function test_unavailable_or_unsupported_images_fall_back_without_following_redirects_or_upscaling(): void
    {
        $base = 'https://image.tmdb.org/t/p/original/';
        $bytes = $this->png();
        Http::fake([
            $base.'small.png' => Http::response($bytes),
            $base.'bad.jpg' => Http::response('invalid'),
            $base.'moved.png' => Http::response('', 302, ['Location' => 'https://example.test/other.jpg']),
            $base.'big.jpg' => Http::response('', 200, ['Content-Length' => 10_000_000]),
            $base.'offline.jpg' => Http::failedConnection(),
        ]);
        $full = explode(' ', explode(', ', InfoPreview::forImage($base.'small.png')->srcset())[2])[0];
        $this->assertSame($bytes, $this->get($full)->assertHeader('Content-Type', 'image/png')->getContent());
        foreach (['bad.jpg', 'moved.png', 'big.jpg'] as $name) {
            $this->get(explode(' ', InfoPreview::forImage($base.$name)->srcset())[0])->assertRedirect($base.$name);
        }
        foreach (['https://example.test/a.jpg', $base.'../test.png', $base.'cover.jpg?extra', '/storage/../x.jpg'] as $url) {
            $this->assertNull(InfoPreview::forImage($url));
        }
        Http::assertSentCount(4);
        $offline = $base.'offline.jpg';
        $this->get(explode(' ', InfoPreview::forImage($offline)->srcset())[0])->assertRedirect($offline);
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(480, 720));

        return ob_get_clean();
    }
}
