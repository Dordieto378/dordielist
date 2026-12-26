<?php

namespace App\Http\Controllers;

use App\Models\AnilistAuthor;
use App\Models\AnilistGenre;
use App\Models\AnilistStudio;
use App\Models\AnilistTag;
use App\Models\Chapter;
use App\Models\Collection;
use App\Models\CollectionItem;
use App\Models\DoujinAuthor;
use App\Models\DoujinPublisher;
use App\Models\DoujinTag;
use App\Models\Favorite;
use App\Models\Media;
use App\Models\TmdbGenre;
use App\Models\TmdbKeyword;
use App\Models\TmdbProductionCompany;
use App\Support\DoujinAuthorLinks;
use App\Models\VnDeveloper;
use App\Models\VnLanguage;
use App\Models\VnTag;
use App\Support\VndbLanguages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class CategoryController extends Controller
{
    private ?array $dordieWatchMediaIds = null;

    private function displayCategoryTitle(string $category): string
    {
        return match (strtoupper($category)) {
            'ANIMES' => 'ANIME',
            'HENTAIS' => 'HENTAI',
            'MANGAS' => 'MANGA',
            'MANHWAS' => 'MANHWA',
            'LIGHT-NOVELS' => 'LIGHT NOVELS',
            'VISUAL-NOVEL' => 'VISUAL-NOVEL',
            'DOUJINS' => 'DOUJINS',
            'MOVIES' => 'MOVIES',
            default => strtoupper(str_replace('-', ' ', $category)),
        };
    }

    private function toCard($row): array
    {
        if (is_array($row) && isset($row['url'], $row['cover'])) {
            return $row;
        }

        if ($row->type === 'doujin') {
            $title = $row->title_english ?: ($row->slug ?: 'No Title');

            $cover = $row->cover_url ?: null;
            if ($cover && !preg_match('#^https?://#i', $cover)) {
                $cover = \Storage::url(ltrim($cover, '/'));
            }
            if (!$cover) {
                $cover = asset('images/no-image.jpg');
            }

            return [
                'id' => $row->id,
                'url' => route('doujins.show', ['media' => $row->id]),
                'cover' => $cover,
                'title' => $title,
                'nsfw' => (int) ($row->isNsfw ?? 0) === 1,
            ];
        }

        if ($row instanceof Media) {
            $isVN = $row->type === 'vn';
            $isMovie = $row->type === 'movie';

            return [
                'id' => $row->id,
                'url' => $isVN
                    ? route('vn.show', ['id' => $row->id])
                    : ($isMovie
                        ? route('movies.show', ['media' => $row->id])
                        : route('media.show', ['id' => $row->id])),
                'cover' => $row->cover_url ?: asset('images/no-image.jpg'),
                'title' => $row->title_english ?: ($row->title_romaji ?: ($row->title_native ?: 'No Title')),
                'nsfw' => (int) ($row->isNsfw ?? 0) === 1,
                'dordieWatchLaunchUrl' => $this->dordieWatchLaunchUrl($row),
            ];
        }

        return [
            'id' => 0,
            'url' => '#',
            'cover' => asset('images/no-image.jpg'),
            'title' => 'No Title',
            'nsfw' => false,
            'dordieWatchLaunchUrl' => null,
        ];
    }

    private function dordieWatchLaunchUrl(Media $media): ?string
    {
        if (! in_array(strtolower((string) $media->type), ['anime', 'hentai', 'movie'], true)) {
            return null;
        }

        if (! isset($this->dordieWatchMediaIdSet()[$media->id])) {
            return null;
        }

        $manifestUrl = URL::temporarySignedRoute(
            'dordiewatch.media',
            now()->addMinutes(10),
            ['media' => $media->id]
        );

        return 'dordiewatch://open?manifest='.rtrim(strtr(base64_encode($manifestUrl), '+/', '-_'), '=');
    }

    private function dordieWatchMediaIdSet(): array
    {
        return $this->dordieWatchMediaIds ??= DB::table('dordiewatch_media')
            ->pluck('media_id')
            ->mapWithKeys(fn (int $id): array => [$id => true])
            ->all();
    }

    private function eraLabel(int $decade): string
    {
        if ($decade >= 1900 && $decade < 2000) {
            return substr((string) $decade, 2, 2).'s';
        }

        return $decade.'s';
    }

    private function collectionFilterData(Request $request, string $itemType, string $mediaType): array
    {
        $mediaIds = Media::query()
            ->select('id')
            ->where('type', $mediaType);

        $options = collect();

        $hasFavorites = Favorite::query()
            ->where('favoritable_type', $itemType)
            ->whereIn('favoritable_id', clone $mediaIds)
            ->exists();

        if ($hasFavorites) {
            $options->push([
                'value' => 'favorites',
                'label' => 'Favorites',
            ]);
        }

        $collections = Collection::query()
            ->where('is_system', false)
            ->whereHas('items', fn (Builder $query) => $query
                ->where('item_type', $itemType)
                ->whereIn('item_id', clone $mediaIds))
            ->orderBy('name')
            ->get(['id', 'name']);

        foreach ($collections as $collection) {
            $options->push([
                'value' => (string) $collection->id,
                'label' => $collection->name,
            ]);
        }

        $selected = $this->selectedCollectionValues($request, 'collection', $options);
        $selectedBlacklist = $this->selectedCollectionValues($request, 'collection_blacklist', $options);

        return [
            'collectionOptions' => $options->all(),
            'selectedCollection' => $selected,
            'selectedCollectionBlacklist' => $selectedBlacklist,
        ];
    }

    private function selectedCollectionValues(Request $request, string $key, \Illuminate\Support\Collection $options): array
    {
        $validValues = $options->pluck('value')->all();

        $selected = $request->query($key, []);
        if (! is_array($selected)) {
            $selected = explode(',', (string) $selected);
        }

        return collect($selected)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '' && in_array($value, $validValues, true))
            ->unique()
            ->values()
            ->all();
    }

    private function applyCollectionFilter(Builder $query, array $selected, string $itemType): void
    {
        foreach ($selected as $selectedValue) {
            if ($selectedValue === 'favorites') {
                $query->whereIn('id', Favorite::query()
                    ->select('favoritable_id')
                    ->where('favoritable_type', $itemType));

                continue;
            }

            $query->whereIn('id', CollectionItem::query()
                ->select('item_id')
                ->where('item_type', $itemType)
                ->where('collection_id', (int) $selectedValue));
        }
    }

    private function applyCollectionBlacklistFilter(Builder $query, array $selected, string $itemType): void
    {
        foreach ($selected as $selectedValue) {
            if ($selectedValue === 'favorites') {
                $query->whereNotIn('id', Favorite::query()
                    ->select('favoritable_id')
                    ->where('favoritable_type', $itemType));

                continue;
            }

            $query->whereNotIn('id', CollectionItem::query()
                ->select('item_id')
                ->where('item_type', $itemType)
                ->where('collection_id', (int) $selectedValue));
        }
    }

    public function show(Request $request, $category, $listFilter = 'all', $mediaStatus = 'all', $titleOrder = 'none', $scoreOrder = 'none', $dateOrder = 'none')
    {
        $normalized = strtoupper($category);

        if ($normalized === 'DOUJINS') {
            $q = Media::query()
                ->where('type', 'doujin')
                ->with(['doujinAuthors:id,name']);

            $collectionFilter = $this->collectionFilterData($request, 'doujins', 'doujin');
            $this->applyCollectionFilter($q, $collectionFilter['selectedCollection'], 'doujins');
            $this->applyCollectionBlacklistFilter($q, $collectionFilter['selectedCollectionBlacklist'], 'doujins');

            $listFilter = $request->query('list_filter', $listFilter);
            if ($listFilter === 'PLANNING') {
                $q->where(fn ($query) => $query->where('list_status', 'PLANNING')->orWhereNull('list_status')
                    ->orWhereRaw("TRIM(list_status) = ''"));
            } elseif (in_array($listFilter, array_keys(Media::READING_LIST_OPTIONS), true)) {
                $q->where('list_status', $listFilter);
            } else {
                $listFilter = 'all';
            }

            $nameOrder = $request->query('name_order', 'none');
            $scoreOrder = $request->query('score_order', $scoreOrder);
            if (in_array($scoreOrder, ['personal_desc', 'personal_asc'], true)) {
                $q->orderByRaw('user_score IS NULL')
                    ->orderBy('user_score', $scoreOrder === 'personal_desc' ? 'desc' : 'asc');
            } else {
                $scoreOrder = 'none';
            }

            $selectedAuthors = $request->query('author', []);
            if (!is_array($selectedAuthors)) {
                $selectedAuthors = array_filter(array_map('trim', explode(',', (string) $selectedAuthors)));
            }
            $selectedAuthors = array_values(array_filter($selectedAuthors));

            foreach ($selectedAuthors as $author) {
                $q->whereHas('doujinAuthors', fn ($query) => $query->where('name', $author));
            }

            $selectedDoujinTagFilter = $request->query('doujin_tag_filter');
            if ($selectedDoujinTagFilter === 'with') {
                $q->has('doujinTags');
            } elseif ($selectedDoujinTagFilter === 'without') {
                $q->doesntHave('doujinTags');
            } else {
                $selectedDoujinTagFilter = '';
            }

            $doujinPublishers = DoujinPublisher::orderBy('name')->get();
            $publisherParam = $request->query('publisher');
            $publisherId = is_scalar($publisherParam) ? filter_var($publisherParam, FILTER_VALIDATE_INT) : null;
            $selectedPublisher = $doujinPublishers->firstWhere('id', $publisherId);
            $doujinTagOptions = DoujinTag::orderBy('name')->get(['id', 'publisher_id', 'name']);
            $tagParam = $request->query('doujin_tags', []);
            $requestedTags = collect(is_array($tagParam) ? $tagParam : explode(',', (string) $tagParam))
                ->filter(fn ($id) => is_scalar($id) && ctype_digit((string) $id))->map(fn ($id) => (int) $id);
            $selectedDoujinTags = $selectedPublisher && $selectedDoujinTagFilter !== 'without'
                ? $doujinTagOptions->where('publisher_id', $selectedPublisher->id)->whereIn('id', $requestedTags)->values()
                : collect();
            if ($selectedPublisher) {
                $q->where('doujin_publisher_id', $selectedPublisher->id);
                foreach ($selectedDoujinTags as $tag) {
                    $q->whereHas('doujinTags', fn ($query) => $query->whereKey($tag->id)
                        ->where('publisher_id', $selectedPublisher->id));
                }
            }

            $titleExpr = 'COALESCE(NULLIF(title_english,""), slug)';
            if ($nameOrder === 'az') {
                $q->orderByRaw("$titleExpr ASC")
                    ->orderBy('id', 'asc');
            } elseif ($nameOrder === 'za') {
                $q->orderByRaw("$titleExpr DESC")
                    ->orderBy('id', 'asc');
            } else {
                $q->orderBy('id', 'asc');
            }

            $perPage = 40;
            $p = $q->paginate($perPage)->appends($request->query());

            $allAuthorRows = DoujinAuthor::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'doujin'))
                ->orderBy('name')
                ->get(['name', 'twitter_url', 'patreon_url', 'fanbox_url', 'pixiv_url']);
            $allAuthors = $allAuthorRows->pluck('name')->all();
            $allAuthorLinks = $allAuthorRows
                ->mapWithKeys(fn (DoujinAuthor $author) => [
                    $author->name => DoujinAuthorLinks::payload($author),
                ]);
            $showImport = $request->user()?->role?->role !== 'Viewer';
            $doujinOptions = $showImport
                ? Media::where('type', 'doujin')->orderBy('title_english')->orderBy('id')->get(['id', 'title_english', 'slug'])
                    ->map(fn (Media $entry) => ['id' => $entry->id, 'title' => $entry->title_english ?: ($entry->slug ?: 'No Title')])
                : collect();
            $cards = $p->getCollection()
                ->map(fn ($row) => $this->toCard($row))
                ->values();
            $p->setCollection($cards);

            return view('category', [
                'category' => $this->displayCategoryTitle($normalized),
                'categorySlug' => strtolower($category),
                'media' => $cards->all(),
                'paginatedMedia' => $p,
                'listFilter' => $listFilter,
                'scoreOrder' => $scoreOrder,
                'nameOrder' => $nameOrder,
                'allAuthors' => $allAuthors,
                'allAuthorLinks' => $allAuthorLinks,
                'doujinImportAuthors' => $showImport ? DoujinAuthor::orderBy('name')->pluck('name') : collect(),
                'doujinOptions' => $doujinOptions,
                'selectedAuthors' => $selectedAuthors,
                'doujinPublishers' => $doujinPublishers,
                'doujinTagOptions' => $doujinTagOptions,
                'selectedPublisher' => $selectedPublisher,
                'selectedDoujinTags' => $selectedDoujinTags,
                'selectedDoujinTagFilter' => $selectedDoujinTagFilter,
                ...$collectionFilter,
            ]);
        }

        if ($normalized === 'VISUAL-NOVEL') {
            $q = Media::query()
                ->where('type', 'vn')
                ->with(['vnTags:id,name', 'vnLanguages:id,name', 'vnDevelopers:id,name']);

            $collectionFilter = $this->collectionFilterData($request, 'visual-novel', 'vn');
            $this->applyCollectionFilter($q, $collectionFilter['selectedCollection'], 'visual-novel');
            $this->applyCollectionBlacklistFilter($q, $collectionFilter['selectedCollectionBlacklist'], 'visual-novel');

            $listFilter = strtolower($request->query('list_filter', 'all'));
            if ($listFilter !== 'all') {
                $q->where('list_status', strtoupper($listFilter));
            }

            $titleOrder = $request->query('title_order', 'none');
            $scoreOrder = $request->query('score_order', 'none');
            $yearOrder = $request->query('year_order', 'none');

            if ($tagsCsv = $request->query('tags')) {
                foreach (explode(',', $tagsCsv) as $tag) {
                    $tag = trim($tag);
                    if ($tag !== '') {
                        $q->whereHas('vnTags', fn ($query) => $query->where('name', $tag));
                    }
                }
            }

            $selectedLanguages = $request->query('language', []);
            if (!is_array($selectedLanguages)) {
                $selectedLanguages = explode(',', $selectedLanguages);
            }
            $selectedLanguages = array_values(array_filter(
                array_map('trim', $selectedLanguages),
                fn ($language) => $language !== ''
            ));
            foreach ($selectedLanguages as $language) {
                $q->whereHas('vnLanguages', fn ($query) => $query->where('name', $language));
            }

            $selectedDevelopers = $request->query('developers', '');
            $devArr = $selectedDevelopers ? explode(',', $selectedDevelopers) : [];
            foreach ($devArr as $developer) {
                $developer = trim($developer);
                if ($developer !== '') {
                    $q->whereHas('vnDevelopers', fn ($query) => $query->where('name', $developer));
                }
            }

            if ($year = $request->query('year')) {
                $q->where('year', (int) $year);
            }

            $titleExpr = 'COALESCE(NULLIF(title_english,""), NULLIF(title_romaji,""), NULLIF(title_native,""))';

            if ($scoreOrder !== 'none') {
                $q->orderBy(
                    str_contains($scoreOrder, 'avg') ? 'avg_score' : 'user_score',
                    str_contains($scoreOrder, 'desc') ? 'desc' : 'asc'
                )->orderBy('id', 'asc');
            } elseif ($yearOrder !== 'none') {
                $q->orderBy('year', $yearOrder === 'year_desc' ? 'desc' : 'asc')
                    ->orderBy('id', 'asc');
            } elseif ($titleOrder !== 'none') {
                $q->orderByRaw("$titleExpr ".($titleOrder === 'za' ? 'DESC' : 'ASC'))
                    ->orderBy('id', 'asc');
            } else {
                $q->orderByRaw("$titleExpr ASC")
                    ->orderBy('id', 'asc');
            }

            $perPage = 40;
            $p = $q->paginate($perPage)->appends($request->query());

            $allTags = VnTag::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'vn'))
                ->orderBy('name')
                ->pluck('name')
                ->all();

            $allDevelopers = VnDeveloper::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'vn'))
                ->orderBy('name')
                ->pluck('name')
                ->all();

            $allLanguageCodes = VnLanguage::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'vn'))
                ->orderBy('name')
                ->pluck('name')
                ->all();
            $allLanguages = VndbLanguages::options($allLanguageCodes);

            $allYears = Media::where('type', 'vn')
                ->whereNotNull('year')
                ->distinct()
                ->orderBy('year')
                ->pluck('year')
                ->toArray();

            $cards = $p->getCollection()
                ->map(fn ($row) => $this->toCard($row))
                ->values();

            $p->setCollection($cards);

            return view('category', [
                'category' => $this->displayCategoryTitle($normalized),
                'categorySlug' => strtolower($category),
                'media' => $cards->all(),
                'paginatedMedia' => $p,
                'listFilter' => $listFilter,
                'titleOrder' => $titleOrder,
                'scoreOrder' => $scoreOrder,
                'yearOrder' => $yearOrder,
                'allTags' => $allTags,
                'selectedTags' => array_filter(explode(',', (string) $request->query('tags', ''))),
                'allDevelopers' => $allDevelopers,
                'selectedDevelopers' => $devArr,
                'allLanguages' => $allLanguages,
                'selectedLanguages' => $selectedLanguages,
                'allYears' => $allYears,
                'selectedYears' => (array) $request->query('year', []),
                ...$collectionFilter,
            ]);
        }

        $q = Media::query()->with([
            'anilistGenres:id,name',
            'anilistTags:id,name',
            'anilistStudios:id,name',
            'anilistAuthors:id,name',
            'tmdbGenres:id,name',
            'tmdbKeywords:id,name',
            'tmdbProductionCompanies:id,name',
        ]);

        $studioParam = $request->query('studio', '');
        $selectedStudio = is_array($studioParam)
            ? array_filter($studioParam)
            : array_filter(array_map('trim', explode(',', (string) $studioParam)));

        $authorParam = $request->query('author', '');
        $selectedAuthor = is_array($authorParam)
            ? array_filter($authorParam)
            : array_filter(array_map('trim', explode(',', (string) $authorParam)));

        $categoryTypes = match ($normalized) {
            'ANIMES' => ['anime'],
            'HENTAIS' => ['hentai'],
            'MANGAS' => ['manga'],
            'MANHWAS' => ['manhwa'],
            'LIGHT-NOVELS' => ['light_novel'],
            'MOVIES' => ['movie'],
            default => ['anime', 'hentai', 'manga', 'manhwa', 'light_novel'],
        };

        $q->whereIn('type', $categoryTypes);

        $supportsFormatFilter = in_array($normalized, ['ANIMES', 'HENTAIS'], true);
        $formatParam = $request->query('format', '');
        $selectedFormat = is_array($formatParam)
            ? strtoupper(trim((string) reset($formatParam)))
            : strtoupper(trim((string) $formatParam));
        if (! $supportsFormatFilter) {
            $selectedFormat = '';
        } elseif ($selectedFormat !== '') {
            $q->where('format', $selectedFormat);
        }

        $collectionItemType = strtolower($normalized);
        $collectionFilter = $this->collectionFilterData($request, $collectionItemType, $categoryTypes[0]);
        $this->applyCollectionFilter($q, $collectionFilter['selectedCollection'], $collectionItemType);
        $this->applyCollectionBlacklistFilter($q, $collectionFilter['selectedCollectionBlacklist'], $collectionItemType);

        if (in_array($normalized, ['ANIMES', 'HENTAIS'], true)) {
            foreach ($selectedStudio as $studio) {
                if ($studio !== '') {
                    $q->whereHas('anilistStudios', fn ($query) => $query->where('name', $studio));
                }
            }
        }

        if ($normalized === 'MOVIES') {
            foreach ($selectedStudio as $production) {
                if ($production !== '') {
                    $q->whereHas('tmdbProductionCompanies', fn ($query) => $query->where('name', $production));
                }
            }
        }

        if (in_array($normalized, ['MANGAS', 'MANHWAS', 'LIGHT-NOVELS'], true)) {
            foreach ($selectedAuthor as $author) {
                if ($author !== '') {
                    $q->whereHas('anilistAuthors', fn ($query) => $query->where('name', $author));
                }
            }
        }

        $selectedEra = (string) $request->query('era', '');
        if ($selectedEra !== '' && preg_match('/^\d+$/', $selectedEra)) {
            $eraStart = (int) $selectedEra;
            $q->whereBetween('year', [$eraStart, $eraStart + 9]);
        } else {
            $selectedEra = '';
        }

        if ($year = $request->query('year')) {
            $q->where('year', $year);
        }

        $genreParams = $request->query('genre', []);
        if (!is_array($genreParams)) {
            $genreParams = array_map('trim', explode(',', (string) $genreParams));
        }
        $genreParams = array_values(array_filter($genreParams, fn ($genre) => $genre !== ''));

        foreach ($genreParams as $genre) {
            $relation = $normalized === 'MOVIES' ? 'tmdbGenres' : 'anilistGenres';
            $q->whereHas($relation, fn ($query) => $query->where('name', $genre));
        }

        $dordieWatchFilterParam = $request->query('dordiewatch_filter', '');
        $selectedDordieWatchFilter = is_array($dordieWatchFilterParam)
            ? (string) reset($dordieWatchFilterParam)
            : (string) $dordieWatchFilterParam;
        if (! in_array($selectedDordieWatchFilter, ['exclude', 'only'], true)) {
            $selectedDordieWatchFilter = '';
        }

        if (in_array($normalized, ['ANIMES', 'HENTAIS', 'MOVIES'], true)) {
            if ($selectedDordieWatchFilter === 'exclude') {
                $q->whereNotIn('id', DB::table('dordiewatch_media')->select('media_id'));
            } elseif ($selectedDordieWatchFilter === 'only') {
                $q->whereIn('id', DB::table('dordiewatch_media')->select('media_id'));
            }
        } else {
            $selectedDordieWatchFilter = '';
        }

        $supportsReadingFilter = in_array($normalized, ['MANGAS', 'MANHWAS', 'LIGHT-NOVELS'], true);
        $selectedAvailableToRead = $supportsReadingFilter && $request->boolean('available_to_read');
        $selectedNoAvailableToRead = $supportsReadingFilter && ! $selectedAvailableToRead
            && $request->boolean('no_available_to_read');
        if ($selectedAvailableToRead || $selectedNoAvailableToRead) {
            $readableMedia = Chapter::query()
                ->select('media_fk')
                ->whereNotNull('media_fk')
                ->whereHas('pages', fn ($query) => $query->where('file_path', '!=', ''));

            if ($selectedNoAvailableToRead) {
                $q->whereNotIn('id', $readableMedia);
            } else {
                $q->whereIn('id', $readableMedia);
            }
        }

        if ($tagsCsv = $request->query('tags')) {
            foreach (explode(',', $tagsCsv) as $tag) {
                $tag = trim($tag);
                if ($tag !== '') {
                    $relation = $normalized === 'MOVIES' ? 'tmdbKeywords' : 'anilistTags';
                    $q->whereHas($relation, fn ($query) => $query->where('name', $tag));
                }
            }
        }

        if ($listFilter !== 'all') {
            $q->where('list_status', $listFilter);
        }
        if ($mediaStatus !== 'all') {
            $q->where('media_status', $mediaStatus);
        }

        $titleExpr = 'COALESCE(NULLIF(title_english,""), NULLIF(title_romaji,""), NULLIF(title_native,""))';

        if ($scoreOrder !== 'none') {
            $scoreColumn = str_contains($scoreOrder, 'avg')
                ? ($normalized === 'MOVIES' ? 'tmdb_vote_average' : 'avg_score')
                : 'user_score';
            $q->orderBy(
                $scoreColumn,
                str_contains($scoreOrder, 'desc') ? 'desc' : 'asc'
            )->orderBy('id', 'asc');
        } elseif ($dateOrder !== 'none') {
            $col = str_contains($dateOrder, 'start') ? 'start_date'
                : (str_contains($dateOrder, 'updated') ? 'list_updated_at'
                    : (str_contains($dateOrder, 'created') ? 'list_created_at' : 'start_date'));
            $q->orderBy($col, str_contains($dateOrder, 'desc') ? 'desc' : 'asc')
                ->orderBy('id', 'asc');
        } elseif ($titleOrder !== 'none') {
            $q->orderByRaw("$titleExpr ".($titleOrder === 'za' ? 'DESC' : 'ASC'))
                ->orderBy('id', 'asc');
        } else {
            $q->orderByRaw("$titleExpr ASC")
                ->orderBy('id', 'asc');
        }

        $perPage = 40;
        $p = $q->paginate($perPage)->appends($request->query());

        $allGenres = ($normalized === 'MOVIES' ? TmdbGenre::query() : AnilistGenre::query())
            ->whereHas('media', fn ($query) => $query->whereIn('type', $normalized === 'MOVIES'
                ? ['movie']
                : ['anime', 'hentai', 'manga', 'manhwa', 'light_novel']))
            ->orderBy('name')
            ->pluck('name')
            ->all();

        $allTags = ($normalized === 'MOVIES' ? TmdbKeyword::query() : AnilistTag::query())
            ->whereHas('media', fn ($query) => $query->whereIn('type', $normalized === 'MOVIES'
                ? ['movie']
                : ['anime', 'hentai', 'manga', 'manhwa', 'light_novel']))
            ->orderBy('name')
            ->pluck('name')
            ->all();

        $allYears = Media::whereIn('type', $categoryTypes)
            ->whereNotNull('year')
            ->distinct()
            ->orderBy('year')
            ->pluck('year')
            ->map(fn ($year) => (int) $year)
            ->filter(fn ($year) => $year > 0)
            ->toArray();

        $formatLabels = [
            'TV' => 'TV',
            'TV_SHORT' => 'TV Short',
            'OVA' => 'OVA',
            'ONA' => 'ONA',
            'MOVIE' => 'Movie',
            'SPECIAL' => 'Special',
            'MUSIC' => 'Music',
            'MANGA' => 'Manga',
            'NOVEL' => 'Novel',
            'ONE_SHOT' => 'One Shot',
        ];
        $allFormats = ! $supportsFormatFilter
            ? []
            : Media::query()
                ->whereIn('type', $categoryTypes)
                ->whereNotNull('format')
                ->where('format', '!=', '')
                ->distinct()
                ->orderBy('format')
                ->pluck('format')
                ->map(fn ($format) => [
                    'value' => $format,
                    'label' => $formatLabels[$format] ?? str((string) $format)->replace('_', ' ')->title()->toString(),
                ])
                ->values()
                ->all();

        $allEras = collect($allYears)
            ->map(fn ($year) => intdiv((int) $year, 10) * 10)
            ->unique()
            ->sort()
            ->values()
            ->map(fn ($decade) => [
                'value' => (string) $decade,
                'label' => $this->eraLabel((int) $decade),
            ])
            ->all();

        $allStudios = [];
        if ($normalized === 'ANIMES') {
            $allStudios = AnilistStudio::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'anime'))
                ->orderBy('name')
                ->pluck('name')
                ->all();
        } elseif ($normalized === 'HENTAIS') {
            $allStudios = AnilistStudio::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'hentai'))
                ->orderBy('name')
                ->pluck('name')
                ->all();
        } elseif ($normalized === 'MOVIES') {
            $allStudios = TmdbProductionCompany::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'movie'))
                ->orderBy('name')
                ->pluck('name')
                ->all();
        }

        $allAuthors = [];
        if ($normalized === 'MANGAS') {
            $allAuthors = AnilistAuthor::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'manga'))
                ->orderBy('name')
                ->pluck('name')
                ->all();
        } elseif ($normalized === 'MANHWAS') {
            $allAuthors = AnilistAuthor::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'manhwa'))
                ->orderBy('name')
                ->pluck('name')
                ->all();
        } elseif ($normalized === 'LIGHT-NOVELS') {
            $allAuthors = AnilistAuthor::query()
                ->whereHas('media', fn ($query) => $query->where('type', 'light_novel'))
                ->orderBy('name')
                ->pluck('name')
                ->all();
        }

        $cards = $p->getCollection()->map(fn ($row) => $this->toCard($row))->values();
        $p->setCollection($cards);

        return view('category', [
            'category' => $this->displayCategoryTitle($normalized),
            'categorySlug' => strtolower($category),
            'media' => $cards->all(),
            'paginatedMedia' => $p,
            'listFilter' => $listFilter,
            'mediaStatus' => $mediaStatus,
            'titleOrder' => $titleOrder,
            'scoreOrder' => $scoreOrder,
            'dateOrder' => $dateOrder,
            'allTags' => $allTags,
            'allGenres' => $allGenres,
            'selectedGenres' => $genreParams,
            'allYears' => $allYears,
            'selectedYears' => (array) $request->query('year', []),
            'allFormats' => $allFormats,
            'supportsFormatFilter' => $supportsFormatFilter,
            'selectedFormat' => $selectedFormat,
            'allEras' => $allEras,
            'selectedEra' => $selectedEra,
            'allStudios' => $allStudios,
            'selectedStudio' => $selectedStudio,
            'allAuthors' => $allAuthors,
            'selectedAuthor' => $selectedAuthor,
            'selectedDordieWatchFilter' => $selectedDordieWatchFilter,
            'supportsReadingFilter' => $supportsReadingFilter,
            'selectedAvailableToRead' => $selectedAvailableToRead,
            'selectedNoAvailableToRead' => $selectedNoAvailableToRead,
            ...$collectionFilter,
        ]);
    }
}
