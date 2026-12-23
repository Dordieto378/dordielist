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

class DoujinPagesTest extends TestCase
{
    use DatabaseTransactions;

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
