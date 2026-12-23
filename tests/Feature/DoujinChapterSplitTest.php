<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\DoujinAuthor;
use App\Models\DoujinPublisher;
use App\Models\DoujinTag;
use App\Models\Favorite;
use App\Models\Media;
use App\Models\ReadingProgress;
use App\Models\Role;
use App\Models\User;
use App\Support\DoujinChapterSplitter;
use App\Support\DoujinMediaDeleter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoujinChapterSplitTest extends TestCase
{
    use DatabaseTransactions;

    public function test_chapters_become_independent_items_with_progress_metadata_and_related_entries(): void
    {
        Storage::fake('public');
        $user = $this->manager();
        $media = $this->doujin();
        $title = $media->title_english;
        $author = DoujinAuthor::create(['name' => 'Split Author '.Str::random(10)]);
        $media->doujinAuthors()->attach($author);
        $publisher = DoujinPublisher::where('name', 'FAKKU')->firstOrFail();
        $media->update(['doujin_publisher_id' => $publisher->id, 'description' => 'Series description.']);
        $tag = DoujinTag::firstOrCreate(['publisher_id' => $publisher->id, 'name' => 'Adventure']);
        $media->doujinTags()->attach($tag);
        $collection = Collection::create(['name' => 'Split Scope '.Str::random(10), 'is_system' => false]);
        CollectionItem::create(['collection_id' => $collection->id, 'item_type' => 'doujins', 'item_id' => $media->id]);
        Favorite::create(['favoritable_type' => 'doujins', 'favoritable_id' => $media->id, 'title' => $title]);
        $first = $this->chapter($media, 1, 2);
        $second = $this->chapter($media, 2.5, 3);
        $third = $this->chapter($media, 10, 1);
        $page = $second->pages()->where('page_number', 2)->firstOrFail();
        $oldPath = $page->file_path;
        $progress = ReadingProgress::create([
            'user_id' => $user->user_id, 'media_id' => $media->id,
            'chapter_id' => $second->id, 'page_id' => $page->id, 'page_number' => 2,
            'view' => 'scroll', 'scroll_offset' => 0.4, 'recorded_at' => 1000,
        ]);

        $this->assertSame(2, app(DoujinChapterSplitter::class)->split($media));
        $entries = $media->fresh()->doujinSeries->entries;
        $this->assertSame([$title.' - Chapter 1', $title.' - Chapter 2.5', $title.' - Chapter 10'], $entries->pluck('title_english')->all());
        $this->assertSame($media->id, $entries[0]->id);
        foreach ($entries as $entry) {
            $this->assertSame(1, Chapter::where('media_fk', $entry->id)->count());
            $this->assertSame(1, (int) $entry->chapters_cnt);
            $this->assertSame([$author->id], $entry->doujinAuthors->modelKeys());
            $this->assertSame($publisher->id, $entry->doujin_publisher_id);
            $this->assertSame('Series description.', $entry->description);
            $this->assertSame([$tag->id], $entry->doujinTags->modelKeys());
            $this->assertTrue(Favorite::where('favoritable_type', 'doujins')->where('favoritable_id', $entry->id)->exists());
            $this->assertTrue(CollectionItem::where('collection_id', $collection->id)->where('item_id', $entry->id)->exists());
            Storage::disk('public')->assertExists($entry->cover_url);
            $this->assertSame(0, app(DoujinChapterSplitter::class)->split($entry));
        }
        $this->assertSame($entries[1]->id, $progress->fresh()->media_id);
        $this->assertSame($second->id, $progress->fresh()->chapter_id);
        $this->assertSame($page->id, $progress->fresh()->page_id);
        $this->assertSame(0.4, $progress->fresh()->scroll_offset);
        Storage::disk('public')->assertMissing($oldPath);
        $this->assertSame('page 2', Storage::disk('public')->get($page->fresh()->file_path));
        $this->assertStringStartsWith('doujin/'.$entries[1]->id.'/', $page->fresh()->file_path);

        $this->actingAs($user);
        foreach ($entries as $index => $entry) {
            $response = $this->get(route('doujins.show', ['media' => $entry->id]))->assertOk()
                ->assertViewHas('pageCount', [2, 3, 1][$index])
                ->assertViewHas('prequels', fn ($items) => $items->modelKeys() === ($index > 0 ? [$entries[$index - 1]->id] : []))
                ->assertViewHas('sequels', fn ($items) => $items->modelKeys() === ($index < 2 ? [$entries[$index + 1]->id] : []))
                ->assertDontSee('<div>Chapters</div>', false)->assertDontSee('id="chaptersGrid"', false);
            if ($index > 0) $response->assertSee(route('doujins.show', ['media' => $entries[$index - 1]->id]), false);
            if ($index < 2) $response->assertSee(route('doujins.show', ['media' => $entries[$index + 1]->id]), false);
        }
        $this->get(route('category', ['category' => 'doujins', 'collection' => $collection->id]))->assertOk()
            ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 3)
            ->assertSee($entries[1]->title_english)->assertSee($entries[2]->title_english);
        $this->get(route('chapters.page', ['media' => $entries[1]->id, 'chapter' => 2.5]))->assertOk()
            ->assertViewHas('pageNumber', 2)->assertViewHas('readerView', 'scroll');

        $this->patch(route('doujin.entry.update', ['media' => $entries[1]->id]), [
            'title_english' => 'Custom Chapter Title', 'author' => $author->name,
        ])->assertRedirect();
        $this->assertSame($title.' - Chapter 1', $media->fresh()->title_english);
        $this->assertSame('Custom Chapter Title', $entries[1]->fresh()->title_english);
        app(DoujinMediaDeleter::class)->delete($media->fresh());
        Storage::disk('public')->assertExists($entries[1]->fresh()->cover_url);
        Storage::disk('public')->assertExists($entries[2]->fresh()->cover_url);
        $this->get(route('doujins.show', ['media' => $entries[1]->id]))->assertOk()
            ->assertViewHas('prequels', fn ($items) => $items->isEmpty());
    }

    public function test_a_failed_split_restores_records_and_already_moved_directories(): void
    {
        Storage::fake('public');
        $media = $this->doujin();
        $title = $media->title_english;
        $this->chapter($media, 1);
        $second = $this->chapter($media, 2);
        $third = $this->chapter($media, 3);
        $outside = $this->chapter($this->doujin(), 1);
        $outside->pages()->first()->update(['file_path' => dirname($third->pages()->first()->file_path).'/shared.jpg']);
        $before = Storage::disk('public')->allFiles('doujin');

        try {
            app(DoujinChapterSplitter::class)->split($media);
            $this->fail('A shared chapter directory must not be moved.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('shared', $exception->getMessage());
        }

        $this->assertSame($title, $media->fresh()->title_english);
        $this->assertNull($media->fresh()->doujin_series_id);
        $this->assertSame(3, Chapter::where('media_fk', $media->id)->count());
        $this->assertSame($media->id, $second->fresh()->media_fk);
        $this->assertEqualsCanonicalizing($before, Storage::disk('public')->allFiles('doujin'));
    }

    public function test_a_new_multi_chapter_upload_splits_and_a_folder_reimport_is_skipped(): void
    {
        Storage::fake('public');
        $this->actingAs($this->manager());
        $title = 'New Split Upload '.Str::random(10);
        $author = 'New Split Author '.Str::random(10);
        $path = storage_path('framework/testing/split-upload-'.Str::uuid().'.zip');
        $this->beforeApplicationDestroyed(fn () => @unlink($path));
        $zip = new \PharData($path);
        $zip->addFromString('Chapter 1/001.jpg', 'first');
        $zip->addFromString('Chapter 2/001.jpg', 'second');
        unset($zip);
        $payload = [
            'relative_path' => 'Library/'.$author.'/'.$title.'.zip',
            'archive' => new UploadedFile($path, $title.'.zip', 'application/zip', null, true),
        ];
        $response = $this->postJson(route('doujin.upload'), $payload)->assertOk()->assertJson(['skipped' => false]);
        $first = Media::findOrFail($response->json('media_id'));
        $this->assertCount(2, $first->doujinSeries->entries);
        foreach ($first->doujinSeries->entries as $entry) {
            $this->assertSame([$author], $entry->doujinAuthors->pluck('name')->all());
            Storage::disk('public')->assertExists($entry->cover_url);
        }
        $this->postJson(route('doujin.upload'), $payload)->assertOk()->assertJson(['skipped' => true]);
        $this->assertSame(2, $first->doujinSeries->entries()->count());
    }

    public function test_uploading_chapters_to_an_existing_doujin_creates_independent_items(): void
    {
        Storage::fake('public');
        $this->actingAs($this->manager());
        $media = $this->doujin();
        $this->chapter($media, 1);
        $path = storage_path('framework/testing/split-content-'.Str::uuid().'.zip');
        $this->beforeApplicationDestroyed(fn () => @unlink($path));
        $zip = new \PharData($path);
        $zip->addFromString('Chapter 2/001.jpg', 'second');
        $zip->addFromString('Chapter 3/001.jpg', 'third');
        unset($zip);

        $this->postJson(route('chapters.upload', ['media' => $media->id]), [
            'archive' => new UploadedFile($path, 'chapters.zip', 'application/zip', null, true),
        ])->assertOk()->assertJson(['ok' => true]);
        $entries = $media->fresh()->doujinSeries->entries;
        $this->assertCount(3, $entries);
        foreach ($entries as $entry) {
            $this->assertSame(1, Chapter::where('media_fk', $entry->id)->count());
            Storage::disk('public')->assertExists($entry->cover_url);
        }
    }

    private function doujin(): Media
    {
        return Media::create([
            'type' => 'doujin', 'title_english' => 'Split Series '.Str::random(10),
            'slug' => 'split-series-'.Str::lower(Str::random(12)),
        ]);
    }

    private function chapter(Media $media, float $number, int $pages = 1): Chapter
    {
        $chapter = Chapter::create([
            'item_type' => 'doujin', 'item_id' => $media->id, 'media_fk' => $media->id,
            'chapter_number' => $number, 'chapter_title' => 'Chapter '.$number,
        ]);
        for ($page = 1; $page <= $pages; $page++) {
            $path = 'doujin/'.$media->id.'/Chapter '.$number.'/'.$page.'.jpg';
            Storage::disk('public')->put($path, 'page '.$page);
            $chapter->pages()->create(['page_number' => $page, 'file_path' => $path]);
        }

        return $chapter;
    }

    private function manager(): User
    {
        $role = Role::where('role', 'Admin')->firstOrFail();

        return User::create([
            'username' => 'doujin-split-'.Str::lower(Str::random(12)),
            'email' => Str::random(12).'@example.test', 'password' => 'password',
            'status' => 'active', 'role_id' => $role->role_id,
        ]);
    }
}
