<?php

namespace Tests\Feature;

use App\Models\DoujinAuthor;
use App\Models\DoujinPublisher;
use App\Models\DoujinTag;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoujinEntryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_add_doujin_popup_accepts_author_folders_and_previews_a_batch(): void
    {
        $response = $this
            ->actingAs($this->manager())
            ->get(route('category', ['category' => 'doujins']))
            ->assertOk()
            ->assertSee('id="doujinFolderInput"', false)
            ->assertSee('webkitdirectory', false)
            ->assertSee('id="doujinImportFiles"', false)
            ->assertSee('id="doujinImportEditor"', false)
            ->assertSee('name="title_english"', false)
            ->assertSee('name="publisher_id"', false)
            ->assertSee('name="description"', false)
            ->assertSee('data-doujin-relation-picker="prequels"', false)
            ->assertSee('data-doujin-relation-picker="sequels"', false)
            ->assertDontSee('name="new_author[]"', false);

        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@id="doujinImportEditor" and not(@disabled) and not(contains(concat(" ", normalize-space(@class), " "), " hidden "))]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="doujinImportEditor"]//select[@name="list_status"]/option[@value="PLANNING" and @selected]')->length);
        $this->assertSame(1, $xpath->query('//*[@id="doujinImportEditor"]//select[@name="list_status"]/option[@value="COMPLETED"]')->length);
        $this->assertSame(1, $xpath->query('//button[@id="submitAddDoujinBtn" and @disabled]')->length);
    }

    public function test_uploaded_doujin_rejects_multiple_new_authors(): void
    {
        Storage::fake('public');

        $title = 'Upload Multi '.Str::lower(Str::random(8));
        $firstAuthor = 'Upload Artist One '.Str::lower(Str::random(8));
        $secondAuthor = 'Upload Artist Two '.Str::lower(Str::random(8));
        $zipPath = $this->makeDoujinZip();
        $this->beforeApplicationDestroyed(fn () => @unlink($zipPath));

        $this
            ->actingAs($this->manager())
            ->postJson(route('doujin.upload'), [
                'title_english' => $title,
                'existing_author' => '',
                'new_author' => [$firstAuthor, $secondAuthor, ''],
                'archive' => new UploadedFile($zipPath, 'doujin.zip', 'application/zip', null, true),
            ])
            ->assertStatus(422);

        $this->assertDatabaseMissing('media', ['type' => 'doujin', 'title_english' => $title]);
    }

    public function test_uploaded_doujin_reuses_one_author_without_splitting_the_name(): void
    {
        Storage::fake('public');
        $author = $this->author('Upload Artist, Partner and Friend');
        $author->update(['twitter_url' => 'https://example.test/original-social']);
        $title = 'Upload Single '.Str::lower(Str::random(8));
        $zipPath = $this->makeDoujinZip();
        $this->beforeApplicationDestroyed(fn () => @unlink($zipPath));

        $this->actingAs($this->manager())
            ->post(route('doujin.upload'), [
                'title_english' => $title,
                'existing_author' => $author->name,
                'author_twitter_url' => ['https://example.test/ignored-upload-social'],
                'archive' => new UploadedFile($zipPath, 'doujin.zip', 'application/zip', null, true),
            ])
            ->assertRedirect();

        $media = Media::query()
            ->where('type', 'doujin')
            ->where('title_english', $title)
            ->firstOrFail();

        $this->assertSame([$author->id], $media->doujinAuthors->modelKeys());
        $this->assertSame('https://example.test/original-social', $author->fresh()->twitter_url);
        Storage::disk('public')->assertExists('doujin/'.$media->id.'/001/001.jpg');
    }

    public function test_doujin_entry_edit_changes_its_author_without_editing_artist_details(): void
    {
        $author = $this->author('Original Entry Artist');
        $target = $this->author('New Entry Artist');
        $target->update(['twitter_url' => 'https://example.test/existing-social']);
        $media = $this->doujin('Edit Doujin');
        $media->doujinAuthors()->attach($author->id);

        $this
            ->actingAs($this->manager())
            ->patch(route('doujin.entry.update', ['media' => $media]), [
                'title_english' => 'Edited Doujin Title',
                'author' => $target->name,
                'author_name' => 'Ignored Artist Rename',
                'author_twitter_url' => ['https://twitter.example/renamed'],
                'author_patreon_url' => [''],
                'author_fanbox_url' => [''],
                'author_pixiv_url' => [''],
            ])
            ->assertRedirect();

        $author->refresh();
        $media->refresh();

        $this->assertSame('Edited Doujin Title', $media->title_english);
        $this->assertSame([$target->id], $media->doujinAuthors->modelKeys());
        $this->assertSame($target->name, $target->fresh()->name);
        $this->assertSame('https://example.test/existing-social', $target->fresh()->twitter_url);
        $this->assertDatabaseMissing('doujin_authors', ['name' => 'Ignored Artist Rename']);
    }

    public function test_doujin_entry_edit_can_add_or_reuse_a_new_author_name(): void
    {
        $this->actingAs($this->manager());
        $media = $this->doujin('Entry With New Author');
        $newName = 'Created From Edit '.Str::random(8);
        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => $media->title_english,
            'new_author' => $newName,
        ])->assertRedirect();

        $author = DoujinAuthor::where('name', $newName)->firstOrFail();
        $this->assertSame([$author->id], $media->fresh()->doujinAuthors->modelKeys());
        $second = $this->doujin('Another Entry With New Author');
        $this->patch(route('doujin.entry.update', $second), [
            'title_english' => $second->title_english,
            'new_author' => $newName,
        ])->assertRedirect();
        $this->assertSame([$author->id], $second->fresh()->doujinAuthors->modelKeys());
        $this->assertSame(1, DoujinAuthor::where('name', $newName)->count());
    }

    public function test_edit_doujin_popup_contains_title_author_and_relation_fields(): void
    {
        $author = $this->author('Simple Entry Artist');
        $media = $this->doujin('Simple Entry');
        $media->doujinAuthors()->attach($author);
        $this->actingAs($this->manager())->get(route('doujins.show', $media))
            ->assertOk()
            ->assertDontSee('Upload Chapter(s)')
            ->assertDontSee('mediaContentUploadModal', false)
            ->assertDontSee('mediaContentUploadForm', false)
            ->assertSee('name="title_english"', false)
            ->assertSee('name="new_author"', false)
            ->assertSee('name="author"', false)
            ->assertSee('name="list_status"', false)
            ->assertSee('name="user_score"', false)
            ->assertSee('data-doujin-relation-picker="prequels"', false)
            ->assertSee('data-doujin-relation-picker="sequels"', false)
            ->assertDontSee('name="author_name"', false)
            ->assertDontSee('data-author-link-group', false);
    }

    public function test_doujin_defaults_to_planning_and_edit_can_change_list_and_score(): void
    {
        $this->actingAs($this->manager());
        $artist = $this->author('Scored Entry Artist');
        $media = $this->doujin('Scored Entry');
        $this->assertSame('PLANNING', $media->list_status);
        $media->doujinAuthors()->attach($artist);
        $url = route('doujin.entry.update', $media);
        $edit = ['title_english' => $media->title_english, 'author' => $artist->name];
        $this->patch($url, $edit + ['list_status' => 'PAUSED', 'user_score' => 82])
            ->assertRedirect()->assertSessionMissing('doujin_update_error');
        $this->assertSame('PAUSED', $media->refresh()->list_status);
        $this->assertSame(82, $media->user_score);
        $this->get(route('doujins.show', $media))->assertOk()
            ->assertDontSee('<div>List</div>', false)->assertSee('<div>82%</div>', false)
            ->assertSee('value="PAUSED" selected', false)->assertDontSee('>Unlisted</option>', false);

        $this->patch($url, $edit + ['list_status' => 'WATCHING', 'user_score' => 101])
            ->assertRedirect()->assertSessionHas('doujin_update_error');
        $this->patch($url, $edit)->assertRedirect();
        $this->assertSame('PAUSED', $media->refresh()->list_status);
        $this->assertSame(82, $media->user_score);

        $this->patch($url, $edit + ['user_score' => 0])->assertRedirect();
        $this->assertSame(0, $media->refresh()->user_score);
        $this->patch($url, $edit + ['list_status' => ''])
            ->assertRedirect()->assertSessionHas('doujin_update_error');
        $this->patch($url, $edit + ['user_score' => ''])->assertRedirect();
        $this->assertSame('PAUSED', $media->refresh()->list_status);
        $this->assertNull($media->user_score);
    }

    public function test_doujin_category_combines_list_and_score_with_existing_filters(): void
    {
        $this->actingAs($this->manager());
        $artist = $this->author('Filtered Entry Artist');
        $low = $this->doujin('Low Score');
        $high = $this->doujin('High Score');
        $unscored = $this->doujin('Unscored');
        $planned = $this->doujin('Planned Entry');
        $legacy = $this->doujin('Older Entry');
        $legacy->update(['list_status' => null]);
        $unrelated = $this->doujin('Other Artist');
        foreach ([$low, $high, $unscored, $planned, $legacy] as $entry) {
            $entry->doujinAuthors()->attach($artist);
        }
        $low->update(['list_status' => 'COMPLETED', 'user_score' => 15]);
        $high->update(['list_status' => 'COMPLETED', 'user_score' => 100]);
        $unscored->update(['list_status' => 'COMPLETED']);
        $unrelated->update(['list_status' => 'COMPLETED', 'user_score' => 99]);
        $filters = ['category' => 'doujins', 'list_filter' => 'COMPLETED', 'author' => $artist->name, 'name_order' => 'az'];
        foreach ([
            'personal_desc' => [$high->id, $low->id, $unscored->id],
            'personal_asc' => [$low->id, $high->id, $unscored->id],
        ] as $order => $ids) {
            $response = $this->get(route('category', $filters + ['score_order' => $order]))
                ->assertOk()->assertSee('value="'.$order.'" selected', false)
                ->assertSee('value="COMPLETED" selected', false)
                ->assertSee($order === 'personal_desc' ? '>High to Low</option>' : '>Low to High</option>', false)
                ->assertDontSee('Personal (High to Low)');
            $this->assertSame($ids, array_column($response->viewData('media'), 'id'));
            $this->assertStringContainsString('score_order='.$order, $response->viewData('paginatedMedia')->url(2));
        }

        $pathFilter = route('category', ['category' => 'doujins', 'listFilter' => 'PLANNING', 'author' => $artist->name]);
        $response = $this->get($pathFilter)->assertOk()->assertSee('value="PLANNING" selected', false)
            ->assertDontSee('>Unlisted</option>', false);
        $this->assertSame([$planned->id, $legacy->id], array_column($response->viewData('media'), 'id'));

        $stats = $this->get(route('settings.stats'))->assertOk()
            ->assertSee(route('category', ['category' => 'doujins', 'listFilter' => 'COMPLETED']));
        $completed = Media::where('type', 'doujin')->where('list_status', 'COMPLETED')->count();
        $this->assertSame($completed, $stats->viewData('categories')['doujin']['lists']['COMPLETED']['count']);
        $this->assertArrayNotHasKey('', $stats->viewData('categories')['doujin']['lists']);
    }

    public function test_doujin_entry_edit_cannot_clear_its_only_author(): void
    {
        $author = $this->author('Required Entry Artist');
        $media = $this->doujin('Required Author Entry');
        $media->doujinAuthors()->attach($author);
        $this->actingAs($this->manager())->patch(route('doujin.entry.update', $media), [
            'title_english' => 'Should Not Save',
            'author' => '',
            'new_author' => '',
        ])->assertRedirect()->assertSessionHas('doujin_update_error');
        $this->assertSame('Required Author Entry', $media->fresh()->title_english);
        $this->assertSame([$author->id], $media->fresh()->doujinAuthors->modelKeys());
    }

    public function test_folder_upload_reuses_one_existing_author_for_multiple_doujins(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $first = $this->author('Folder Artist One');
        $first->update(['twitter_url' => 'https://example.test/artist-one']);
        $soloTitle = 'Solo '.Str::random(8);
        $sharedTitle = 'Shared '.Str::random(8);

        $soloResponse = $this->uploadFolderZip('Collection/'.$first->name.'/'.$soloTitle.'.zip')
            ->assertOk()->assertJsonPath('skipped', false);
        $sharedResponse = $this->uploadFolderZip('Collection/'.$first->name.'/'.$sharedTitle.'.zip')
            ->assertOk()->assertJsonPath('skipped', false);

        $solo = Media::findOrFail($soloResponse->json('media_id'));
        $shared = Media::findOrFail($sharedResponse->json('media_id'));
        $this->assertSame('PLANNING', $solo->list_status);
        $this->assertSame($soloTitle, $solo->title_english);
        $this->assertSame($sharedTitle, $shared->title_english);
        $this->assertSame([$first->id], $solo->doujinAuthors->modelKeys());
        $this->assertSame([$first->id], $shared->doujinAuthors->modelKeys());
        $this->assertSame(1, DoujinAuthor::where('name', $first->name)->count());
        $this->assertSame('https://example.test/artist-one', $first->fresh()->twitter_url);
        $this->assertSame('doujin/'.$shared->id.'/001/001.jpg', $shared->cover_url);
        Storage::disk('public')->assertExists($shared->cover_url);
        $this->assertSame([], Storage::disk('local')->allFiles('doujin-upload-chunks'));
    }

    public function test_reimporting_a_title_reuses_its_single_author_without_duplicating_the_doujin(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $first = $this->author('Existing Folder Artist');
        $title = 'Existing Folder Title '.Str::random(8);
        $existing = $this->doujin($title);
        $existing->doujinAuthors()->attach($first);

        $this->uploadFolderZip('Collection/'.$first->name.'/'.$title.'.zip')
            ->assertOk()
            ->assertJsonPath('skipped', true)
            ->assertJsonPath('media_id', $existing->id);

        $this->assertSame(1, Media::where('type', 'doujin')->where('title_english', $title)->count());
        $this->assertSame([$first->id], $existing->fresh()->doujinAuthors->modelKeys());
    }

    public function test_folder_upload_saves_edited_details_and_keeps_existing_entries_on_retry(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $publisher = DoujinPublisher::create(['name' => 'Import Publisher '.Str::random(8)]);
        $prequel = $this->doujin('Import Prequel');
        $sequel = $this->doujin('Import Sequel');
        $title = 'Edited Title '.Str::random(8);
        $author = 'New Import Author '.Str::random(8);
        $path = 'Collection/Folder Author/ZIP Title.zip';
        $details = [
            'title_english' => $title,
            'list_status' => 'COMPLETED',
            'new_author' => [$author],
            'publisher_id' => $publisher->id,
            'description' => 'Written before uploading.',
            'tags' => ['Mystery', 'Adventure'],
            'prequels' => [$prequel->id],
            'sequels' => [$sequel->id],
        ];

        $response = $this->uploadFolderZip($path, metadata: $details)->assertOk()->assertJsonPath('skipped', false);
        $media = Media::findOrFail($response->json('media_id'));
        $this->assertSame($title, $media->title_english);
        $this->assertSame('COMPLETED', $media->list_status);
        $this->assertSame([$author], $media->doujinAuthors->pluck('name')->all());
        $this->assertSame($publisher->id, $media->doujin_publisher_id);
        $this->assertSame($details['description'], $media->description);
        $this->assertSame(['Adventure', 'Mystery'], $media->doujinTags->pluck('name')->all());
        $this->assertSame([$prequel->id], $media->doujinPrequels->modelKeys());
        $this->assertSame([$sequel->id], $media->doujinSequels->modelKeys());

        $this->uploadFolderZip($path, metadata: [...$details, 'description' => 'Retry text', 'list_status' => 'PAUSED'])
            ->assertOk()->assertJsonPath('skipped', true)->assertJsonPath('media_id', $media->id);
        $this->assertSame($details['description'], $media->refresh()->description);
        $this->assertSame('COMPLETED', $media->list_status);
    }

    public function test_multi_chapter_folder_upload_applies_metadata_and_connects_the_ends_of_the_series(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $publisher = DoujinPublisher::create(['name' => 'Series Publisher '.Str::random(8)]);
        $author = $this->author('Selected Import Author');
        $prequel = $this->doujin('Before the Series');
        $sequel = $this->doujin('After the Series');
        $title = 'Import Series '.Str::random(8);

        $response = $this->uploadFolderZip('Collection/Folder Author/Series.zip', metadata: [
            'title_english' => $title,
            'list_status' => 'CURRENT',
            'existing_author' => $author->name,
            'publisher_id' => $publisher->id,
            'description' => 'Series synopsis.',
            'tags' => ['Adventure'],
            'prequels' => [$prequel->id],
            'sequels' => [$sequel->id],
        ], chapters: 2)->assertOk();
        $entries = Media::findOrFail($response->json('media_id'))->doujinSeries->entries;
        $this->assertSame([$title.' - Chapter 1', $title.' - Chapter 2'], $entries->pluck('title_english')->all());
        [$first, $last] = $entries->all();
        foreach ($entries as $entry) {
            $this->assertSame('CURRENT', $entry->list_status);
            $this->assertSame([$author->id], $entry->doujinAuthors->modelKeys());
            $this->assertSame($publisher->id, $entry->doujin_publisher_id);
            $this->assertSame('Series synopsis.', $entry->description);
            $this->assertSame(['Adventure'], $entry->doujinTags->pluck('name')->all());
        }
        $this->assertSame([$prequel->id], $first->doujinPrequels->modelKeys());
        $this->assertSame([$last->id], $first->doujinSequels->modelKeys());
        $this->assertSame([$sequel->id], $last->doujinSequels->modelKeys());
    }

    public function test_folder_upload_rejects_tags_without_a_publisher(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $title = 'Invalid Metadata '.Str::random(8);
        $tag = 'Unscoped Import Tag '.Str::random(8);

        $this->uploadFolderZip('Collection/Folder Author/'.$title.'.zip', metadata: ['tags' => [$tag]])
            ->assertUnprocessable()->assertJsonPath('message', 'Choose a publisher before adding tags.');
        $this->assertDatabaseMissing('media', ['type' => 'doujin', 'title_english' => $title]);
        $this->assertFalse(DoujinTag::where('name', $tag)->exists());
    }

    public function test_folder_names_with_and_are_stored_as_one_author(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $separateAuthor = $this->author('Artist One');
        $folderName = $separateAuthor->name.' and Artist Two';
        $title = 'Single Folder Name '.Str::random(8);

        $response = $this->uploadFolderZip('Collection/'.$folderName.'/'.$title.'.zip')->assertOk();
        $media = Media::findOrFail($response->json('media_id'));

        $this->assertSame([$folderName], $media->doujinAuthors->pluck('name')->all());
        $this->assertNotContains($separateAuthor->id, $media->doujinAuthors->modelKeys());
    }

    public function test_folder_upload_rejects_invalid_paths_without_creating_doujins(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $before = Media::where('type', 'doujin')->count();

        $this->uploadFolderZip('Collection/../Unsafe.zip')->assertStatus(422);
        $this->uploadFolderZip('Collection/MissingAuthor.zip')->assertStatus(422);
        $this->uploadFolderZip('Collection/Artist/Extra/Too Deep.zip')->assertStatus(422);

        $this->assertSame($before, Media::where('type', 'doujin')->count());
    }

    public function test_folder_upload_accepts_zip_files_with_pages_directly_inside(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->actingAs($this->manager());
        $artist = 'Flat ZIP Artist '.Str::random(8);
        $title = 'Flat ZIP Title '.Str::random(8);

        $response = $this->uploadFolderZip('Collection/'.$artist.'/'.$title.'.zip', true)
            ->assertOk()
            ->assertJsonPath('skipped', false);

        $media = Media::findOrFail($response->json('media_id'));
        $this->assertSame('doujin/'.$media->id.'/001/001.jpg', $media->cover_url);
        $this->assertSame(1, (int) $media->chapters_cnt);
        Storage::disk('public')->assertExists($media->cover_url);
    }

    public function test_import_refreshes_an_existing_cover_using_chapter_and_page_order(): void
    {
        Storage::fake('public');
        $media = $this->doujin('Import Cover Order');
        $root = 'doujin/'.$media->id;
        $firstPage = $root.'/Chapter 1/001.jpg';
        $laterChapterPage = $root.'/Chaper 2.5/001.jpg';

        foreach ([$laterChapterPage, $root.'/Chapter 1/010.jpg', $firstPage] as $path) {
            Storage::disk('public')->put($path, 'image');
        }
        $media->update(['cover_url' => $laterChapterPage]);

        $this->artisan('doujin:import', [
            'mediaId' => $media->id,
            '--path' => $root,
        ])->assertSuccessful();

        $this->assertSame($firstPage, $media->fresh()->cover_url);
        $entries = $media->fresh()->doujinSeries->entries;
        $this->assertCount(2, $entries);
        Storage::disk('public')->assertExists($entries->last()->cover_url);
        Storage::disk('public')->assertMissing($laterChapterPage);

        foreach ($entries as $entry) {
            $this->artisan('doujin:import', ['mediaId' => $entry->id])->assertSuccessful();
            $this->assertSame(1, \App\Models\Chapter::where('media_fk', $entry->id)->count());
        }
        $this->assertSame(2, $media->fresh()->doujinSeries->entries()->count());
    }

    public function test_sync_refreshes_an_existing_cover_from_chapter_zero(): void
    {
        Storage::fake('public');
        $media = $this->doujin('Sync Cover Order');
        $root = 'doujin/'.$media->id;
        $firstPage = $root.'/Chapter 0/001.jpg';
        $laterChapterPage = $root.'/Chapte 1/01.jpg';

        foreach ([$laterChapterPage, $root.'/Chapter 0/010.jpg', $firstPage] as $path) {
            Storage::disk('public')->put($path, 'image');
        }
        $media->update(['cover_url' => $laterChapterPage]);

        $this->actingAs($this->manager())
            ->post(route('doujin.sync'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Sync complete - created: 0, updated: 1');

        $this->assertSame($firstPage, $media->fresh()->cover_url);
        $entries = $media->fresh()->doujinSeries->entries;
        $this->assertCount(2, $entries);
        Storage::disk('public')->assertExists($entries->last()->cover_url);
        Storage::disk('public')->assertMissing($laterChapterPage);
    }

    private function makeDoujinZip(bool $flat = false, int $chapters = 1): string
    {
        $directory = storage_path('framework/testing');
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $path = $directory.'/doujin-'.Str::uuid().'.zip';
        if ($flat || $chapters > 1) {
            $zip = new \PharData($path);
            for ($chapter = 1; $chapter <= $chapters; $chapter++) {
                $zip->addFromString($flat ? '001.jpg' : sprintf('%03d/001.jpg', $chapter), 'image');
            }

            return $path;
        }

        $fixture = 'UEsDBBQAAAAIAIlMJ11fBD3FBwAAAAUAAAALAAAAMDAxXDAwMS5qcGfLzE1MTwUAUEsBAhQAFAAAAAgAiUwnXV8EPcUHAAAABQAAAAsAAAAAAAAAAAAAAAAAAAAAADAwMVwwMDEuanBnUEsFBgAAAAABAAEAOQAAADAAAAAAAA==';

        file_put_contents($path, base64_decode($fixture, true));

        return $path;
    }

    private function uploadFolderZip(string $relativePath, bool $flat = false, array $metadata = [], int $chapters = 1): \Illuminate\Testing\TestResponse
    {
        $zipPath = $this->makeDoujinZip($flat, $chapters);
        $this->beforeApplicationDestroyed(fn () => @unlink($zipPath));
        $uploadId = (string) Str::uuid();
        $chunks = str_split(file_get_contents($zipPath), 80);
        foreach ($chunks as $index => $chunk) {
            $this->postJson(route('doujin.upload.chunk'), [
                'upload_id' => $uploadId,
                'chunk_index' => $index,
                'total_chunks' => count($chunks),
                'archive_chunk' => UploadedFile::fake()->createWithContent('part'.$index, $chunk),
            ])->assertOk();
        }

        return $this->postJson(route('doujin.upload.complete'), [
            'upload_id' => $uploadId,
            'total_chunks' => count($chunks),
            'original_name' => basename($relativePath),
            'relative_path' => $relativePath,
            ...$metadata,
        ]);
    }

    private function manager(): User
    {
        $role = Role::where('role', 'Admin')->first()
            ?? Role::create(['role' => 'Admin']);

        return User::create([
            'username' => 'doujin-entry-'.Str::lower(Str::random(10)),
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => 'password',
            'status' => 'active',
            'role_id' => $role->role_id,
        ]);
    }

    private function author(string $name): DoujinAuthor
    {
        $name = $name.' '.Str::lower(Str::random(8));

        return DoujinAuthor::create([
            'name' => $name,
            'slug' => Str::slug($name),
        ]);
    }

    private function doujin(string $title): Media
    {
        return Media::create([
            'type' => 'doujin',
            'title_english' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(8)),
        ]);
    }
}
