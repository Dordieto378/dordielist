<?php

namespace Tests\Feature;

use App\Models\DoujinPublisher;
use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class DoujinPublisherSettingsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_create_and_rename_keep_publisher_assignments_and_tags(): void
    {
        $this->signIn();
        $settings = route('settings.doujin-publishers');
        $this->get(route('settings.profile.edit'))->assertOk()->assertSee($settings);
        $name = 'new Publisher '.Str::random(8);
        $this->post(route('settings.doujin-publishers.store'), ['name' => '  '.$name.'  '])
            ->assertRedirect($settings)->assertSessionHasNoErrors();
        $publisher = DoujinPublisher::where('name', $name)->sole();
        [$media, $tag] = $this->taggedItem($publisher);

        $this->get($settings)->assertOk()->assertSee($name)
            ->assertSee(route('settings.doujin-publishers.update', $publisher))
            ->assertSee(route('settings.doujin-publishers.destroy', $publisher))
            ->assertSee('data-confirm=', false)
            ->assertViewHas('publishers', function ($publishers) use ($publisher) {
                $row = $publishers->find($publisher->id);
                return $row->doujins_count === 1 && $row->tags_count === 1;
            });

        $renamed = 'reNamed & Sons '.Str::random(8);
        $this->put(route('settings.doujin-publishers.update', $publisher), ['name' => $renamed])
            ->assertRedirect($settings)->assertSessionHasNoErrors();
        $this->assertSame($renamed, $media->fresh()->doujinPublisher->name);
        $this->assertSame([$tag->id], $media->fresh()->doujinTags->modelKeys());
        $this->get(route('doujins.show', $media))->assertOk()->assertSee($renamed)->assertDontSee($name);
        $this->get(route('category', ['category' => 'doujins', 'publisher' => $publisher->id]))
            ->assertOk()->assertSee($renamed)->assertSee($media->title_english)->assertDontSee($name);
    }

    public function test_invalid_names_do_not_change_publishers_and_the_correct_editor_reopens(): void
    {
        $this->signIn();
        $publisher = DoujinPublisher::create(['name' => 'Original '.Str::random(8)]);
        $other = DoujinPublisher::create(['name' => 'Other '.Str::random(8)]);
        $before = DoujinPublisher::count();
        foreach (['  ', str_repeat('a', 256), ['invalid'], ' '.$other->name.' '] as $invalid) {
            $this->post(route('settings.doujin-publishers.store'), ['name' => $invalid])
                ->assertSessionHasErrors('name');
            $this->put(route('settings.doujin-publishers.update', $publisher), ['name' => $invalid])
                ->assertSessionHasErrors('name')->assertSessionHas('edit_publisher_id', $publisher->id);
        }
        $response = $this->get(route('settings.doujin-publishers'))->assertOk()
            ->assertSee('A publisher with this name already exists.');
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent(), LIBXML_NONET);
        $open = (new \DOMXPath($document))->query('//form[@data-publisher-editor and not(@hidden)]');
        $this->assertSame(1, $open->length);
        $this->assertSame(route('settings.doujin-publishers.update', $publisher), $open->item(0)->getAttribute('action'));
        $this->assertSame($before, DoujinPublisher::count());
        $this->assertSame($publisher->name, $publisher->fresh()->name);
        $this->put(route('settings.doujin-publishers.update', $publisher), ['name' => $publisher->name])
            ->assertSessionHasNoErrors();
    }

    public function test_confirmed_deletion_clears_the_publisher_and_its_tags_but_keeps_doujins(): void
    {
        $this->signIn();
        $publisher = DoujinPublisher::create(['name' => 'Delete '.Str::random(8)]);
        $other = DoujinPublisher::create(['name' => 'Keep '.Str::random(8)]);
        [$media, $tag] = $this->taggedItem($publisher);
        [$otherMedia, $otherTag] = $this->taggedItem($other);
        $delete = route('settings.doujin-publishers.destroy', $publisher);
        $this->delete($delete)->assertSessionHasErrors('delete');
        $this->delete($delete, ['confirm_publisher_id' => $other->id])->assertSessionHasErrors('delete');
        $this->assertModelExists($publisher);

        $this->delete($delete, ['confirm_publisher_id' => (string) $publisher->id])
            ->assertRedirect(route('settings.doujin-publishers'))->assertSessionHasNoErrors();
        $this->assertModelMissing($publisher);
        $this->assertModelMissing($tag);
        $this->assertDatabaseHas('media', ['id' => $media->id, 'doujin_publisher_id' => null]);
        $this->assertDatabaseMissing('doujin_item_tag', ['media_id' => $media->id]);
        $this->assertSame($other->id, $otherMedia->fresh()->doujin_publisher_id);
        $this->assertSame([$otherTag->id], $otherMedia->fresh()->doujinTags->modelKeys());
    }

    public function test_viewers_cannot_manage_publishers(): void
    {
        $settings = route('settings.doujin-publishers');
        $this->get($settings)->assertRedirect(route('login'));
        $this->signIn('Viewer');
        $publisher = DoujinPublisher::create(['name' => 'Protected '.Str::random(8)]);
        $this->get(route('settings.profile.edit'))->assertOk()->assertDontSee($settings);
        $this->get($settings)->assertForbidden();
        $this->post(route('settings.doujin-publishers.store'), ['name' => 'New'])->assertForbidden();
        $this->put(route('settings.doujin-publishers.update', $publisher), ['name' => 'Edit'])->assertForbidden();
        $this->delete(route('settings.doujin-publishers.destroy', $publisher), [
            'confirm_publisher_id' => $publisher->id,
        ])->assertForbidden();
        $this->assertSame($publisher->name, $publisher->fresh()->name);
    }

    private function taggedItem(DoujinPublisher $publisher): array
    {
        $media = $publisher->doujins()->create([
            'type' => 'doujin', 'title_english' => 'Publisher Test '.Str::random(8),
            'slug' => 'publisher-test-'.Str::lower(Str::random(12)),
        ]);
        $tag = $publisher->tags()->create(['name' => 'Color']);
        $media->doujinTags()->attach($tag);

        return [$media, $tag];
    }

    private function signIn(string $role = 'Admin'): void
    {
        $this->actingAs(User::create([
            'username' => 'publisher-'.Str::lower(Str::random(10)),
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => 'password', 'status' => 'active',
            'role_id' => Role::where('role', $role)->firstOrFail()->role_id,
        ]));
    }
}
