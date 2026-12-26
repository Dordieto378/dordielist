<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Role;
use App\Models\User;
use App\Services\AnilistSyncService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnilistSyncServiceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_hiatus_and_cancelled_have_distinct_detail_labels_and_category_filters(): void
    {
        $role = Role::firstOrCreate(['role' => 'Admin']);
        $this->actingAs(User::create([
            'username' => 'anilist-status-'.Str::random(8),
            'email' => Str::random(12).'@example.test',
            'password' => 'password',
            'status' => 'active',
            'role_id' => $role->role_id,
        ]));

        foreach (['HIATUS' => 'On Hiatus', 'CANCELLED' => 'Cancelled'] as $status => $label) {
            $media = Media::create([
                'source' => 'anilist',
                'type' => 'manga',
                'title_english' => 'Status label test '.Str::random(8),
                'slug' => 'status-label-test-'.Str::random(8),
                'media_status' => $status,
            ]);

            $this->get(route('media.show', $media->id))
                ->assertOk()
                ->assertSee('<div>'.$label.'</div>', false);

            $this->get(route('category', ['category' => 'mangas', 'listFilter' => 'all', 'mediaStatus' => $status]))
                ->assertOk()
                ->assertSee('value="'.$status.'" selected', false)
                ->assertViewHas('paginatedMedia', fn ($paginator) =>
                    $paginator->total() === Media::where('type', 'manga')->where('media_status', $status)->count());
        }
    }

    public function test_sync_imports_successful_entries_when_another_list_section_fails(): void
    {
        Media::where('source', 'anilist')->whereIn('source_id', [40443, 999999])->delete();

        $stale = Media::create([
            'type' => 'manga',
            'source' => 'anilist',
            'source_id' => 999999,
            'title_romaji' => 'Stale Local Entry',
            'slug' => 'stale-local-entry-'.Str::lower(Str::random(12)),
        ]);

        Http::fake(function (Request $request) {
            $data = $request->data();
            $query = (string) ($data['query'] ?? '');
            $variables = $data['variables'] ?? [];

            if (str_contains($query, 'Viewer')) {
                return Http::response(['data' => ['Viewer' => ['id' => 745004]]]);
            }

            if (str_contains($query, 'notifications')) {
                return Http::response([
                    'data' => [
                        'Page' => [
                            'pageInfo' => ['hasNextPage' => false],
                            'notifications' => [],
                        ],
                    ],
                ]);
            }

            if (($variables['type'] ?? null) === 'MANGA' && ($variables['status'] ?? null) === 'CURRENT') {
                return Http::response([
                    'data' => [
                        'MediaListCollection' => [
                            'lists' => [[
                                'entries' => [[
                                    'status' => 'CURRENT',
                                    'score' => 0,
                                    'progress' => 6,
                                    'progressVolumes' => 2,
                                    'startedAt' => ['year' => null, 'month' => null, 'day' => null],
                                    'completedAt' => ['year' => null, 'month' => null, 'day' => null],
                                    'media' => [
                                        'id' => 40443,
                                        'type' => 'MANGA',
                                        'format' => 'MANGA',
                                        'title' => [
                                            'english' => null,
                                            'romaji' => 'Bakuon Rettou',
                                            'native' => null,
                                        ],
                                        'coverImage' => ['extraLarge' => null],
                                        'bannerImage' => null,
                                        'description' => null,
                                        'genres' => [],
                                        'startDate' => ['year' => null, 'month' => null, 'day' => null],
                                        'countryOfOrigin' => 'JP',
                                        'status' => 'HIATUS',
                                        'averageScore' => 70,
                                        'tags' => [],
                                        'staff' => ['edges' => []],
                                        'episodes' => null,
                                        'chapters' => 105,
                                        'volumes' => 18,
                                    ],
                                ]],
                            ]],
                        ],
                    ],
                ]);
            }

            if (($variables['type'] ?? null) === 'MANGA' && ($variables['status'] ?? null) === 'PAUSED') {
                return Http::response([
                    'errors' => [[
                        'message' => 'Temporary AniList list failure.',
                    ]],
                ]);
            }

            return Http::response([
                'data' => [
                    'MediaListCollection' => [
                        'lists' => [],
                    ],
                ],
            ]);
        });

        $result = app(AnilistSyncService::class)->sync('fake-token');

        $this->assertTrue($result['partial']);
        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['deleted']);
        $this->assertSame('MANGA', $result['list_failures'][0]['type']);
        $this->assertSame('PAUSED', $result['list_failures'][0]['status']);

        $this->assertDatabaseHas('media', [
            'source' => 'anilist',
            'source_id' => 40443,
            'type' => 'manga',
            'title_romaji' => 'Bakuon Rettou',
            'format' => 'MANGA',
            'list_status' => 'CURRENT',
            'media_status' => 'HIATUS',
            'progress' => 6,
            'progress_volumes' => 2,
        ]);

        Http::assertSent(fn (Request $request) => ($request['variables']['type'] ?? null) === 'MANGA'
            && str_contains($request['query'], 'progressVolumes'));
        foreach (['ANIME', 'MANGA'] as $type) {
            Http::assertSent(fn (Request $request) => ($request['variables']['type'] ?? null) === $type
                && str_contains($request['query'], 'status(version: 2)'));
        }

        $this->assertDatabaseHas('media', [
            'id' => $stale->id,
            'source' => 'anilist',
            'source_id' => 999999,
        ]);
    }
}
