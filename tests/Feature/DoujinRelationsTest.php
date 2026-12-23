<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\DoujinAuthor;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use App\Support\DoujinChapterSplitter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoujinRelationsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_multiple_prequels_and_sequels_are_editable_and_reciprocal(): void
    {
        [$media, $author] = $this->entry();
        $prequels = collect([$this->doujin(), $this->doujin()]);
        $sequels = collect([$this->doujin(), $this->doujin()]);
        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => $media->title_english, 'author' => $author->name, 'relations_present' => 1,
            'prequels' => $prequels->pluck('id')->all(), 'sequels' => $sequels->pluck('id')->all(),
        ])->assertRedirect()->assertSessionMissing('doujin_update_error');
        $this->assertSame($media->slug, $media->fresh()->slug);

        $response = $this->get(route('doujins.show', $media))->assertOk();
        $this->assertEqualsCanonicalizing($prequels->pluck('id')->all(), $response->viewData('prequels')->modelKeys());
        $this->assertEqualsCanonicalizing($sequels->pluck('id')->all(), $response->viewData('sequels')->modelKeys());
        foreach ($prequels as $prequel) {
            $this->assertSame([$media->id], $prequel->doujinSequels->modelKeys());
        }
        foreach ($sequels as $sequel) {
            $this->assertSame([$media->id], $sequel->doujinPrequels->modelKeys());
        }
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(4, $xpath->query('//div[contains(@class,"responsive-info")]//a')->length - 1);
        $this->assertSame(2, $xpath->query('//fieldset[@data-doujin-relation-picker="prequels"]//input[@type="hidden"]')->length);
        $this->assertSame(2, $xpath->query('//fieldset[@data-doujin-relation-picker="sequels"]//input[@type="hidden"]')->length);

        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => 'Updated Relation Title', 'author' => $author->name,
        ])->assertRedirect();
        $this->assertCount(2, $media->fresh()->doujinPrequels);
        $this->assertCount(2, $media->fresh()->doujinSequels);

        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => $media->title_english, 'author' => $author->name, 'relations_present' => 1,
            'sequels' => [$sequels[0]->id],
        ])->assertRedirect();
        $this->assertCount(0, $media->fresh()->doujinPrequels);
        $this->assertSame([$sequels[0]->id], $media->fresh()->doujinSequels->modelKeys());
        $this->assertCount(0, $prequels[0]->fresh()->doujinSequels);
        $this->assertCount(0, $sequels[1]->fresh()->doujinPrequels);

        $this->patch(route('doujin.entry.update', $media), [
            'title_english' => $media->title_english, 'author' => $author->name, 'relations_present' => 1,
        ])->assertRedirect();
        $this->assertCount(0, $media->fresh()->doujinSequels);
        $this->assertCount(0, $sequels[0]->fresh()->doujinPrequels);
    }

    public function test_invalid_relations_do_not_change_titles_or_existing_links(): void
    {
        [$media, $author] = $this->entry();
        $other = $this->doujin();
        $anime = $this->doujin();
        $anime->update(['type' => 'anime']);
        $media->doujinSequels()->attach($other);
        foreach ([
            ['prequels' => [$media->id]],
            ['sequels' => [$media->id]],
            ['prequels' => [$anime->id]],
            ['sequels' => [999999999]],
            ['sequels' => [$other->id, $other->id]],
            ['prequels' => [$other->id], 'sequels' => [$other->id]],
            ['prequels' => 'invalid'],
            ['prequels' => [[$other->id]]],
        ] as $relations) {
            $this->from(route('doujins.show', $media))->patch(route('doujin.entry.update', $media), [
                'title_english' => 'Must Not Be Saved', 'author' => $author->name,
                'relations_present' => 1, ...$relations,
            ])->assertRedirect(route('doujins.show', $media))
                ->assertSessionHas('open_edit_doujin_modal', true)->assertSessionHas('doujin_update_error');
            $this->assertSame($media->title_english, $media->fresh()->title_english);
            $this->assertSame([$other->id], $media->fresh()->doujinSequels->modelKeys());
        }
    }

    public function test_cleared_selections_stay_empty_when_another_field_fails_validation(): void
    {
        [$media, $author] = $this->entry();
        $media->doujinSequels()->attach($this->doujin());
        $this->from(route('doujins.show', $media))->patch(route('doujin.entry.update', $media), [
            'title_english' => '', 'author' => $author->name, 'relations_present' => 1,
        ])->assertRedirect();
        $response = $this->get(route('doujins.show', $media))->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(0, $xpath->query('//fieldset[@data-doujin-relation-picker]//input[@type="hidden"]')->length);
        $this->assertCount(1, $media->fresh()->doujinSequels);
    }

    public function test_new_splits_keep_alternate_links_and_do_not_recreate_removed_links(): void
    {
        Storage::fake('public');
        [$media] = $this->entry();
        $alternate = $this->doujin();
        $media->doujinSequels()->attach($alternate);
        foreach ([1, 2] as $number) {
            $chapter = Chapter::create([
                'item_type' => 'doujin', 'item_id' => $media->id, 'media_fk' => $media->id,
                'chapter_number' => $number, 'chapter_title' => 'Chapter '.$number,
            ]);
            $path = 'doujin/'.$media->id.'/Chapter '.$number.'/1.jpg';
            Storage::disk('public')->put($path, 'page');
            $chapter->pages()->create(['page_number' => 1, 'file_path' => $path]);
        }
        $this->assertSame(1, app(DoujinChapterSplitter::class)->split($media));
        $this->assertCount(2, $media->fresh()->doujinSequels);
        $this->assertSame([$media->id], $alternate->fresh()->doujinPrequels->modelKeys());
        $media->doujinSequels()->sync([]);
        $this->assertSame(0, app(DoujinChapterSplitter::class)->split($media));
        $this->get(route('doujins.show', $media))->assertOk()
            ->assertViewHas('sequels', fn ($items) => $items->isEmpty());
    }

    private function entry(): array
    {
        $role = Role::where('role', 'Admin')->firstOrFail();
        $this->actingAs(User::create([
            'username' => 'doujin-relations-'.Str::lower(Str::random(12)),
            'email' => Str::random(12).'@example.test', 'password' => 'password',
            'status' => 'active', 'role_id' => $role->role_id,
        ]));
        $media = $this->doujin();
        $author = DoujinAuthor::create(['name' => 'Relation Artist '.Str::random(10)]);
        $media->doujinAuthors()->attach($author);

        return [$media, $author];
    }

    private function doujin(): Media
    {
        return Media::create([
            'type' => 'doujin', 'title_english' => 'Relation Item '.Str::random(10),
            'slug' => 'relation-item-'.Str::lower(Str::random(12)),
        ]);
    }
}
