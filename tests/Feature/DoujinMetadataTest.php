<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\DoujinAuthor;
use App\Models\DoujinPublisher;
use App\Models\DoujinTag;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class DoujinMetadataTest extends TestCase
{
    use DatabaseTransactions;

    #[TestWith(['Irodori Comics', 'Romance-centric'])]
    #[TestWith(['FAKKU', 'Full Color'])]
    #[TestWith(['J18', 'Doll Joints'])]
    public function test_publisher_tags_are_available_in_edit_and_filters_before_assignment(string $publisherName, string $seededTag): void
    {
        $author = $this->signIn();
        $publisher = DoujinPublisher::where('name', $publisherName)->firstOrFail();
        $media = $this->doujin($author, $publisher);
        $tag = $publisher->tags()->create(['name' => 'Unused '.Str::random(10)]);

        $category = ['category' => 'doujins', 'publisher' => $publisher->id, 'doujin_tags' => [$tag->id]];
        $edit = $this->get(route('doujins.show', $media))->assertOk();
        $filter = $this->get(route('category', $category))->assertOk()
            ->assertViewHas('selectedDoujinTags', fn ($tags) => $tags->modelKeys() === [$tag->id])
            ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 0);

        foreach ([$edit, $filter] as $response) {
            $options = $response->viewData('doujinTagOptions')->where('publisher_id', $publisher->id);
            $this->assertContains($seededTag, $options->pluck('name')->all());
            $this->assertTrue($options->contains($tag));
        }

        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => $media->title_english, 'author' => $author->name,
            'publisher_id' => $publisher->id, 'tags' => [$tag->name],
        ])->assertRedirect()->assertSessionMissing('doujin_update_error');
        $this->assertSame([$tag->id], $media->fresh()->doujinTags->modelKeys());
        $this->get(route('category', $category))->assertOk()
            ->assertViewHas('paginatedMedia', fn ($items) => $items->getCollection()->pluck('id')->all() === [$media->id]);
    }

    public function test_publisher_description_and_tags_can_be_edited_and_displayed(): void
    {
        $author = $this->signIn();
        $media = $this->doujin($author);
        $fakku = DoujinPublisher::where('name', 'FAKKU')->firstOrFail();
        $irodori = DoujinPublisher::where('name', 'Irodori Comics')->firstOrFail();
        $fakkuColor = DoujinTag::firstOrCreate(['publisher_id' => $fakku->id, 'name' => 'Color']);
        $otherColor = DoujinTag::firstOrCreate(['publisher_id' => $irodori->id, 'name' => 'Color']);
        $description = "First line.\nSecond line with <strong>text</strong>.";
        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => $media->title_english, 'author' => $author->name, 'metadata_present' => 1,
            'publisher_id' => $fakku->id, 'description' => $description, 'tags' => ['Color', 'Adventure', 'color'],
        ])->assertRedirect()->assertSessionMissing('doujin_update_error');

        $media->refresh();
        $this->assertSame($fakku->id, $media->doujin_publisher_id);
        $this->assertSame($description, $media->description);
        $this->assertSame(['Adventure', 'Color'], $media->doujinTags->pluck('name')->all());
        $this->assertContains($fakkuColor->id, $media->doujinTags->modelKeys());
        $this->assertNotContains($otherColor->id, $media->doujinTags->modelKeys());
        $this->assertSame([$fakku->id], $media->doujinTags->pluck('publisher_id')->unique()->all());
        $response = $this->get(route('doujins.show', $media))->assertOk()
            ->assertSee($description)->assertDontSee('<strong>text</strong>', false)
            ->assertSee('name="publisher_id"', false)->assertSee('name="description"', false);
        $this->assertSame(DoujinPublisher::orderBy('name')->pluck('name')->all(), $response->viewData('doujinPublishers')->pluck('name')->all());
        foreach ($media->doujinTags as $tag) {
            $response->assertSee(route('category', ['category' => 'doujins', 'publisher' => $fakku->id, 'doujin_tags' => [$tag->id]]));
        }
    }

    #[TestWith(['2D Market'])]
    #[TestWith(['HMarket'])]
    public function test_publisher_can_be_assigned_and_filtered_without_tags(string $publisherName): void
    {
        $author = $this->signIn();
        $media = $this->doujin($author);
        $this->doujin($author);
        $publisher = DoujinPublisher::where('name', $publisherName)->firstOrFail();

        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => $media->title_english, 'author' => $author->name, 'publisher_id' => $publisher->id,
        ])->assertRedirect()->assertSessionMissing('doujin_update_error');
        $this->assertSame($publisher->id, $media->fresh()->doujin_publisher_id);

        $filter = ['category' => 'doujins', 'publisher' => $publisher->id];
        $this->get(route('doujins.show', $media))->assertOk()
            ->assertSee(route('category', $filter))->assertSee("selected>{$publisherName}</option>", false);
        $this->get(route('category', $filter + ['author' => [$author->name]]))->assertOk()
            ->assertSee("selected>{$publisherName}</option>", false)
            ->assertSee('data-tag-publisher="'.$publisher->id.'"', false)
            ->assertViewHas('paginatedMedia', fn ($items) => $items->getCollection()->pluck('id')->all() === [$media->id]);
    }

    public function test_publisher_changes_clear_old_tags_and_metadata_can_be_removed(): void
    {
        $author = $this->signIn();
        $fakku = DoujinPublisher::where('name', 'FAKKU')->firstOrFail();
        $j18 = DoujinPublisher::where('name', 'J18')->firstOrFail();
        $media = $this->doujin($author, $fakku);
        $tag = DoujinTag::firstOrCreate(['publisher_id' => $fakku->id, 'name' => 'Adventure']);
        $media->doujinTags()->attach($tag);
        $media->update(['description' => 'Keep this description.']);
        $base = ['title_english' => $media->title_english, 'author' => $author->name];

        $this->patch(route('doujin.entry.update', $media), $base)->assertRedirect();
        $this->assertSame($fakku->id, $media->fresh()->doujin_publisher_id);
        $this->assertSame([$tag->id], $media->fresh()->doujinTags->modelKeys());
        $this->assertSame('Keep this description.', $media->fresh()->description);

        $this->patch(route('doujin.entry.update', $media), $base + ['publisher_id' => $j18->id])->assertRedirect();
        $this->assertSame($j18->id, $media->fresh()->doujin_publisher_id);
        $this->assertCount(0, $media->fresh()->doujinTags);
        $this->assertSame('Keep this description.', $media->fresh()->description);

        $this->patch(route('doujin.entry.update', $media), $base + [
            'metadata_present' => 1, 'publisher_id' => null, 'description' => null,
        ])->assertRedirect();
        $this->assertNull($media->fresh()->doujin_publisher_id);
        $this->assertNull($media->fresh()->description);
        $this->assertCount(0, $media->fresh()->doujinTags);
        $this->assertTrue(DoujinTag::whereKey($tag->id)->exists());
    }

    public function test_invalid_metadata_does_not_change_the_entry(): void
    {
        $author = $this->signIn();
        $fakku = DoujinPublisher::where('name', 'FAKKU')->firstOrFail();
        $media = $this->doujin($author, $fakku);
        $tag = DoujinTag::firstOrCreate(['publisher_id' => $fakku->id, 'name' => 'Color']);
        $media->doujinTags()->attach($tag);
        foreach ([
            ['publisher_id' => 999999999],
            ['publisher_id' => [$fakku->id]],
            ['publisher_id' => null, 'tags' => ['Adventure']],
            ['tags' => 'invalid'],
            ['tags' => [['invalid']]],
            ['tags' => [str_repeat('x', 256)]],
            ['description' => ['invalid']],
            ['description' => str_repeat('x', 10001)],
        ] as $metadata) {
            $this->patch(route('doujin.entry.update', $media), [
                'title_english' => 'Must Not Be Saved', 'author' => $author->name, ...$metadata,
            ])->assertRedirect()->assertSessionHas('doujin_update_error');
            $this->assertSame($media->title_english, $media->fresh()->title_english);
            $this->assertSame($fakku->id, $media->fresh()->doujin_publisher_id);
            $this->assertSame([$tag->id], $media->fresh()->doujinTags->modelKeys());
            $this->get(route('doujins.show', $media))->assertOk();
        }
    }

    public function test_doujins_can_be_filtered_by_assigned_tags_with_or_without_a_publisher(): void
    {
        $author = $this->signIn();
        $publisher = DoujinPublisher::where('name', 'FAKKU')->firstOrFail();
        $tagged = $this->doujin($author, $publisher);
        $untagged = $this->doujin($author, $publisher);
        $unassigned = $this->doujin($author);
        $tags = $publisher->tags()->limit(2)->get();
        $tagged->doujinTags()->attach($tags);
        $base = ['category' => 'doujins', 'author' => $author->name];

        foreach (['with' => [$tagged->id], 'without' => [$untagged->id, $unassigned->id]] as $filter => $expected) {
            $response = $this->get(route('category', $base + ['doujin_tag_filter' => $filter]))
                ->assertOk()->assertSeeInOrder(['Doujin with tags', 'Doujin without tags', 'Add Doujins'])
                ->assertViewHas('paginatedMedia', fn ($items) => $items->getCollection()->pluck('id')->all() === $expected);
            $document = new \DOMDocument;
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $checked = $xpath->query('//input[@name="doujin_tag_filter" and @checked]');
            $this->assertSame(1, $checked->length);
            $this->assertSame($filter, $checked->item(0)->getAttribute('value'));
            parse_str(parse_url($response->viewData('paginatedMedia')->url(2), PHP_URL_QUERY), $query);
            $this->assertSame($filter, $query['doujin_tag_filter']);
        }

        $this->get(route('category', $base + [
            'publisher' => $publisher->id, 'doujin_tag_filter' => 'without', 'doujin_tags' => $tags->modelKeys(),
        ]))->assertOk()->assertViewHas('selectedDoujinTags', fn ($tags) => $tags->isEmpty())
            ->assertViewHas('paginatedMedia', fn ($items) => $items->getCollection()->pluck('id')->all() === [$untagged->id]);
        $this->get(route('category', $base))->assertOk()
            ->assertViewHas('selectedDoujinTagFilter', '')
            ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 3);
    }

    public function test_category_tags_are_scoped_to_the_selected_publisher(): void
    {
        $author = $this->signIn();
        $fakku = DoujinPublisher::where('name', 'FAKKU')->firstOrFail();
        $irodori = DoujinPublisher::where('name', 'Irodori Comics')->firstOrFail();
        $scope = Collection::create(['name' => 'Publisher Scope '.Str::random(10), 'is_system' => false]);
        $both = $this->doujin($author, $fakku);
        $colorOnly = $this->doujin($author, $fakku);
        $noTags = $this->doujin($author, $fakku);
        $other = $this->doujin($author, $irodori);
        $unassigned = $this->doujin($author);
        foreach ([$both, $colorOnly, $noTags, $other, $unassigned] as $entry) {
            CollectionItem::create(['collection_id' => $scope->id, 'item_type' => 'doujins', 'item_id' => $entry->id]);
        }
        $color = DoujinTag::firstOrCreate(['publisher_id' => $fakku->id, 'name' => 'Color']);
        $adventure = DoujinTag::firstOrCreate(['publisher_id' => $fakku->id, 'name' => 'Adventure']);
        $otherColor = DoujinTag::firstOrCreate(['publisher_id' => $irodori->id, 'name' => 'Color']);
        $both->doujinTags()->attach([$color->id, $adventure->id]);
        $colorOnly->doujinTags()->attach($color);
        $other->doujinTags()->attach($otherColor);
        $base = ['category' => 'doujins', 'collection' => $scope->id];

        $response = $this->get(route('category', $base + ['doujin_tags' => [$color->id]]))->assertOk()
            ->assertViewHas('selectedPublisher', null)
            ->assertViewHas('selectedDoujinTags', fn ($tags) => $tags->isEmpty())
            ->assertViewHas('paginatedMedia', fn ($items) => $items->total() === 5);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//button[@id="dropdownButtonTags" and @disabled]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="dropdownMenuTags"]/ul[not(@hidden)]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="dropdownMenuTags"]//*[@data-doujin-tag-search]')->length);

        foreach ([
            [[], 3], [[$color->id], 2], [[$color->id, $adventure->id], 1], [[$otherColor->id], 3],
        ] as [$tagIds, $expected]) {
            $this->get(route('category', $base + ['publisher' => $fakku->id, 'doujin_tags' => $tagIds]))
                ->assertOk()->assertViewHas('paginatedMedia', fn ($items) => $items->total() === $expected);
        }
        $response = $this->get(route('category', $base + [
            'publisher' => $irodori->id, 'doujin_tags' => [$otherColor->id],
        ]))->assertOk()->assertViewHas('paginatedMedia', fn ($items) => $items->getCollection()->pluck('id')->all() === [$other->id]);
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//button[@id="dropdownButtonTags" and not(@disabled)]')->length);
        $visible = '//*[@id="dropdownMenuTags"]/ul[not(@hidden)]';
        $this->assertSame(1, $xpath->query($visible)->length);
        $this->assertSame((string) $irodori->id, $xpath->evaluate("string({$visible}/@data-tag-publisher)"));
        $this->assertSame('Color', $xpath->evaluate("normalize-space({$visible}/li[@data-dropdown-type='Tags' and @data-dropdown-name='{$otherColor->id}'])"));
        $this->assertSame((string) $otherColor->id, $xpath->evaluate('string(//*[@id="selectedTags"]//*[@data-remove-dropdown-type="Tags"]/@data-remove-dropdown-name)'));
        parse_str(parse_url($response->viewData('paginatedMedia')->url(2), PHP_URL_QUERY), $query);
        $this->assertSame((string) $irodori->id, $query['publisher']);
        $this->assertSame([(string) $otherColor->id], $query['doujin_tags']);
    }

    private function doujin(DoujinAuthor $author, ?DoujinPublisher $publisher = null): Media
    {
        $media = Media::create([
            'type' => 'doujin', 'title_english' => 'Metadata Item '.Str::random(10),
            'slug' => 'metadata-item-'.Str::lower(Str::random(12)), 'doujin_publisher_id' => $publisher?->id,
        ]);
        $media->doujinAuthors()->attach($author);

        return $media;
    }

    private function signIn(): DoujinAuthor
    {
        $role = Role::where('role', 'Admin')->firstOrFail();
        $this->actingAs(User::create([
            'username' => 'doujin-metadata-'.Str::lower(Str::random(12)),
            'email' => Str::random(12).'@example.test', 'password' => 'password',
            'status' => 'active', 'role_id' => $role->role_id,
        ]));

        return DoujinAuthor::create(['name' => 'Metadata Artist '.Str::random(10)]);
    }
}
