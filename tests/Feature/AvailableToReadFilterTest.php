<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AvailableToReadFilterTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reading_categories_filter_by_uploaded_pages_and_restore_items_when_unchecked(): void
    {
        $this->signIn();

        foreach (['mangas' => 'manga', 'manhwas' => 'manhwa', 'light-novels' => 'light_novel'] as $category => $type) {
            $scope = Collection::create(['name' => 'Reading Filter '.Str::random(12), 'is_system' => false]);
            $readable = $this->item($scope, $category, $type);
            $this->item($scope, $category, $type);
            $emptyChapter = $this->item($scope, $category, $type);
            $emptyPath = $this->item($scope, $category, $type);
            $path = $type === 'light_novel' ? 'reading-test/chapter.html' : 'reading-test/page.jpg';
            $firstChapter = $this->chapter($readable, 1, $path);
            $this->chapter($readable, 2, $path);
            $this->chapter($emptyChapter, 1);
            $this->chapter($emptyPath, 1, '');

            $params = ['category' => $category, 'collection' => $scope->id, 'available_to_read' => 1];
            $response = $this->get(route('category', $params))
                ->assertOk()
                ->assertViewHas('selectedAvailableToRead', true)
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 1
                    && $items->getCollection()->pluck('id')->all() === [$readable->id]);

            $checkbox = $this->checkbox($response->getContent());
            $this->assertNotNull($checkbox);
            $this->assertTrue($checkbox->hasAttribute('checked'));
            parse_str(parse_url($response->viewData('paginatedMedia')->url(2), PHP_URL_QUERY), $paginationQuery);
            $this->assertSame('1', $paginationQuery['available_to_read']);
            $this->assertSame((string) $scope->id, $paginationQuery['collection']);

            foreach ([null, 0] as $unchecked) {
                $params['available_to_read'] = $unchecked;
                $response = $this->get(route('category', $params))
                    ->assertOk()
                    ->assertViewHas('selectedAvailableToRead', false)
                    ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 4);
                $this->assertFalse($this->checkbox($response->getContent())->hasAttribute('checked'));
            }

            $readable->update(['list_status' => 'COMPLETED']);
            $params['available_to_read'] = 1;
            $params['listFilter'] = 'PLANNING';
            $this->get(route('category', $params))->assertOk()
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 0);
            $params['listFilter'] = 'COMPLETED';
            $this->get(route('category', $params))->assertOk()
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 1);

            $firstChapter->pages()->delete();
            Chapter::where('media_fk', $readable->id)->where('id', '!=', $firstChapter->id)->delete();
            $this->get(route('category', $params))->assertOk()
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 0);
        }
    }

    public function test_watching_categories_do_not_show_or_apply_the_reading_filter(): void
    {
        $this->signIn();

        foreach (['animes' => 'anime', 'hentais' => 'hentai', 'movies' => 'movie'] as $category => $type) {
            $scope = Collection::create(['name' => 'Watching Filter '.Str::random(12), 'is_system' => false]);
            $this->item($scope, $category, $type);
            $response = $this->get(route('category', [
                'category' => $category, 'collection' => $scope->id,
                'available_to_read' => 1, 'no_available_to_read' => 1,
            ]))->assertOk()
                ->assertViewHas('selectedAvailableToRead', false)
                ->assertViewHas('selectedNoAvailableToRead', false)
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 1);

            $this->assertNull($this->checkbox($response->getContent()));
            $this->assertNull($this->checkbox($response->getContent(), 'no_available_to_read'));
            $response->assertSee('Only show DordieWatch item');
        }
    }

    public function test_no_available_to_read_includes_missing_or_empty_uploads(): void
    {
        $this->signIn();

        foreach (['mangas' => 'manga', 'manhwas' => 'manhwa', 'light-novels' => 'light_novel'] as $category => $type) {
            $scope = Collection::create(['name' => 'No Reading Filter '.Str::random(12), 'is_system' => false]);
            $readable = $this->item($scope, $category, $type);
            $metadataOnly = $this->item($scope, $category, $type);
            $emptyChapter = $this->item($scope, $category, $type);
            $emptyPath = $this->item($scope, $category, $type);
            $chapter = $this->chapter($readable, 1, 'reading-test/page.jpg');
            $this->chapter($emptyChapter, 1);
            $this->chapter($emptyPath, 1, '');
            $unlinkedChapter = $chapter->replicate();
            $unlinkedChapter->media_fk = null;
            $unlinkedChapter->save();
            $unlinkedChapter->pages()->create(['page_number' => 1, 'file_path' => 'reading-test/unlinked.jpg']);

            $params = ['category' => $category, 'collection' => $scope->id, 'no_available_to_read' => 1];
            $response = $this->get(route('category', $params))->assertOk()
                ->assertViewHas('selectedAvailableToRead', false)
                ->assertViewHas('selectedNoAvailableToRead', true)
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 3
                    && $items->getCollection()->pluck('id')->sort()->values()->all()
                        === collect([$metadataOnly->id, $emptyChapter->id, $emptyPath->id])->sort()->values()->all());
            $this->assertTrue($this->checkbox($response->getContent(), 'no_available_to_read')->hasAttribute('checked'));
            $this->assertFalse($this->checkbox($response->getContent())->hasAttribute('checked'));
            parse_str(parse_url($response->viewData('paginatedMedia')->url(2), PHP_URL_QUERY), $paginationQuery);
            $this->assertSame('1', $paginationQuery['no_available_to_read']);

            $metadataOnly->update(['list_status' => 'COMPLETED']);
            $params['listFilter'] = 'COMPLETED';
            $this->get(route('category', $params))->assertOk()
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 1
                    && $items->getCollection()->first()['id'] === $metadataOnly->id);
            unset($params['listFilter']);
            $params['no_available_to_read'] = 0;
            $response = $this->get(route('category', $params))->assertOk()
                ->assertViewHas('selectedNoAvailableToRead', false)
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 4);
            $this->assertFalse($this->checkbox($response->getContent(), 'no_available_to_read')->hasAttribute('checked'));

            $params['available_to_read'] = 1;
            $params['no_available_to_read'] = 1;
            $response = $this->get(route('category', $params))->assertOk()
                ->assertViewHas('selectedAvailableToRead', true)
                ->assertViewHas('selectedNoAvailableToRead', false)
                ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 1);
            $this->assertFalse($this->checkbox($response->getContent(), 'no_available_to_read')->hasAttribute('checked'));
        }
    }

    private function checkbox(string $html, string $name = 'available_to_read'): ?\DOMElement
    {
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return (new \DOMXPath($document))->query('//input[@name="'.$name.'"]')->item(0);
    }

    private function item(Collection $scope, string $category, string $type): Media
    {
        $media = Media::create([
            'type' => $type, 'title_english' => 'Reading Filter '.Str::random(12),
            'slug' => 'reading-filter-'.Str::lower(Str::random(12)),
            'chapters_cnt' => 100, 'volumes_cnt' => 10, 'list_status' => 'PLANNING',
        ]);
        CollectionItem::create([
            'collection_id' => $scope->id, 'item_type' => $category,
            'item_id' => $media->id, 'title' => $media->title_english,
        ]);

        return $media;
    }

    private function chapter(Media $media, int $number, ?string $path = null): Chapter
    {
        $chapter = Chapter::create([
            'item_type' => $media->type, 'item_id' => $media->id,
            'media_fk' => $media->id, 'chapter_number' => $number,
        ]);
        if ($path !== null) {
            $chapter->pages()->create(['page_number' => 1, 'file_path' => $path]);
        }

        return $chapter;
    }

    private function signIn(): void
    {
        $role = Role::where('role', 'Admin')->first() ?? Role::create(['role' => 'Admin']);
        $this->actingAs(User::create([
            'username' => 'reading-filter-'.Str::lower(Str::random(12)),
            'email' => Str::lower(Str::random(12)).'@example.test', 'password' => 'password',
            'status' => 'active', 'role_id' => $role->role_id,
        ]));
    }
}
