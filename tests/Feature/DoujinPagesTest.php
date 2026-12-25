<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\ChapterPage;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use App\Support\InfoPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoujinPagesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_preview_preserves_landscape_shape_and_uses_the_original_for_larger_sizes(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('WebP support is required for generating previews.');
        }

        config(['filesystems.default' => 'public', 'cache.stores.file.driver' => 'array']);
        $disk = Storage::fake('public');
        $this->signIn();
        $path = 'manga/volume 1.jpg';
        $disk->makeDirectory('manga');
        imagejpeg(imagecreatetruecolor(720, 360), $disk->path($path));
        $preview = InfoPreview::forPath($path);
        $candidates = explode(', ', $preview->srcset());
        $small = explode(' ', $candidates[0])[0];
        $large = explode(' ', $candidates[2])[0];
        $bytes = $this->get($small)->assertOk()->getContent();
        $this->assertSame([360, 180], array_slice(getimagesizefromstring($bytes), 0, 2));
        $this->assertSame($bytes, $this->get($small)->assertOk()->getContent());
        $this->get($large)->assertRedirect($disk->url('manga/volume%201.jpg'));
        $this->assertNull(InfoPreview::forPath('https://example.test/cover.jpg'));
        $this->assertNull(InfoPreview::forPath('manga/missing.jpg'));
        $this->assertNull(InfoPreview::forPath('manga/animation.gif'));
        $this->assertNull(InfoPreview::forPath('light_novel/cover.svg'));
    }

    public function test_info_images_use_smooth_responsive_previews_without_changing_the_reader_file(): void
    {
        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('WebP support is required for generating previews.');
        }

        config(['filesystems.default' => 'public', 'cache.stores.file.driver' => 'array']);
        $disk = Storage::fake('public');
        $this->signIn();
        [$media, $chapter] = $this->doujin(1);
        $page = $chapter->pages()->firstOrFail();
        $path = "doujin/{$media->id}/Chapter 2.5/cover & page 1.png";
        $page->update(['file_path' => $path]);
        $media->update(['cover_url' => $path]);
        $disk->makeDirectory(dirname($path));

        // Alternating single-pixel lines should become even gray when reduced 4:1.
        $source = imagecreatetruecolor(1440, 1920);
        $white = imagecolorallocate($source, 255, 255, 255);
        for ($x = 0; $x < 1440; $x += 2) {
            imageline($source, $x, 0, $x, 1919, $white);
        }
        imagepng($source, $disk->path($path));
        $original = $disk->get($path);

        $response = $this->get(route('doujins.show', $media))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $cover = $xpath->query('//img[@alt="Cover Image"]')->item(0);
        $thumbnail = $xpath->query('//*[@id="pagesGrid"]//img')->item(0);
        $this->assertSame($cover->getAttribute('srcset'), $thumbnail->getAttribute('srcset'));
        $this->assertSame($disk->url($path), $thumbnail->getAttribute('src'));
        $candidates = explode(', ', $thumbnail->getAttribute('srcset'));
        $this->assertCount(3, $candidates);
        foreach ([360, 720, 1080] as $i => $width) {
            [$url, $descriptor] = explode(' ', $candidates[$i]);
            $this->assertSame($width.'w', $descriptor);
            $preview = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
            $image = imagecreatefromstring($preview->getContent());
            $this->assertSame($width, imagesx($image));
            $this->assertSame((int) ($width * 4 / 3), imagesy($image));
            if ($width === 360) {
                foreach ([1, 101, 202, 357] as $x) {
                    $this->assertEqualsWithDelta(128, imagecolorat($image, $x, 100) & 255, 1);
                }
                $this->get($url.'&extra=1')->assertForbidden();
            }
        }
        $this->assertSame($original, $disk->get($path));
        $this->assertSame($path, $page->fresh()->file_path);

        $disk->put($path, $original."\n");
        clearstatcache();
        $this->assertNotSame($thumbnail->getAttribute('srcset'), InfoPreview::forPath($path)->srcset());
        $this->get($url)->assertNotFound();
    }

    public function test_info_page_shows_48_pages_at_a_time_and_links_to_the_selected_reader_page(): void
    {
        $this->signIn();
        [$media, $chapter] = $this->doujin(97);
        $this->doujin(1);

        foreach ([1 => range(1, 48), 2 => range(49, 96), 3 => [97]] as $group => $numbers) {
            $response = $this->get(route('doujins.show', ['media' => $media->id, 'pages_page' => $group]))
                ->assertOk()->assertViewHas('pageCount', 97)
                ->assertViewHas('pagesPaginator', fn ($pages) => $pages->perPage() === 48
                    && $pages->total() === 97 && $pages->currentPage() === $group
                    && $pages->getCollection()->pluck('page_number')->all() === $numbers
                    && $pages->getCollection()->pluck('chapter_id')->unique()->all() === [$chapter->id]);

            $document = new \DOMDocument;
            @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
            $xpath = new \DOMXPath($document);
            $links = $xpath->query('//*[@id="pagesGrid"]/a');
            $this->assertSame(count($numbers), $links->length);
            foreach ($links as $index => $link) {
                $this->assertSame(route('chapters.page', [
                    'media' => $media->id, 'chapter' => '2.5', 'page' => $numbers[$index],
                ]), $link->getAttribute('href'));
                $this->assertSame('Read page '.$numbers[$index], $link->getAttribute('aria-label'));
            }
            $this->assertSame(count($numbers), $xpath->query('//*[@id="pagesGrid"]//img[@loading="lazy"]')->length);
            $this->assertSame((string) $group, $xpath->query('//nav[@aria-label="Doujin pages"]//*[@aria-current="page"]')->item(0)->textContent);
            $this->assertStringContainsString('pages_page=2#pagesGrid', $response->viewData('pagesPaginator')->url(2));
        }

        $this->get(route('chapters.page', ['media' => $media->id, 'chapter' => '2.5', 'page' => 49]))
            ->assertOk()->assertViewHas('pageNumber', 49);
    }

    public function test_empty_and_single_page_doujins_do_not_show_unnecessary_pagination(): void
    {
        $this->signIn();
        [$empty] = $this->doujin(0);
        $this->get(route('doujins.show', $empty))->assertOk()->assertViewHas('pageCount', 0)
            ->assertDontSee('id="pagesGrid"', false)->assertDontSee('aria-label="Doujin pages"', false);

        [$single] = $this->doujin(1);
        $this->get(route('doujins.show', $single))->assertOk()->assertViewHas('pageCount', 1)
            ->assertSee('id="pagesGrid"', false)->assertSee('alt="Page 1"', false)
            ->assertDontSee('aria-label="Doujin pages"', false);
    }

    private function doujin(int $pages): array
    {
        $media = Media::create([
            'type' => 'doujin', 'title_english' => 'Page Grid '.Str::random(10),
            'slug' => 'page-grid-'.Str::lower(Str::random(12)),
        ]);
        $chapter = Chapter::create([
            'item_type' => 'doujin', 'item_id' => $media->id, 'media_fk' => $media->id,
            'chapter_number' => 2.5, 'chapter_title' => 'Chapter 2.5',
        ]);
        $rows = [];
        for ($number = 1; $number <= $pages; $number++) {
            $rows[] = ['chapter_id' => $chapter->id, 'page_number' => $number,
                'file_path' => 'doujin/'.$media->id.'/Chapter 2.5/'.$number.'.jpg'];
        }
        if ($rows !== []) ChapterPage::insert($rows);

        return [$media, $chapter];
    }

    private function signIn(): void
    {
        $role = Role::firstOrCreate(['role' => 'Admin']);
        $this->actingAs(User::create([
            'username' => 'doujin-pages-'.Str::lower(Str::random(12)),
            'email' => Str::random(12).'@example.test', 'password' => 'password',
            'status' => 'active', 'role_id' => $role->role_id,
        ]));
    }
}
