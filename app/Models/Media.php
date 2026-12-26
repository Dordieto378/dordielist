<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Media extends Model
{
    public const READING_LIST_OPTIONS = [
        'CURRENT' => 'Reading',
        'REPEATING' => 'Rereading',
        'PAUSED' => 'Paused',
        'COMPLETED' => 'Completed',
        'DROPPED' => 'Dropped',
        'PLANNING' => 'Planning',
    ];

    public const METADATA_RELATIONS = [
        'anilistTags:id,name',
        'anilistGenres:id,name',
        'anilistStudios:id,name',
        'anilistAuthors:id,name',
        'doujinAuthors:id,name',
        'vnTags:id,name',
        'vnLanguages:id,name',
        'vnDevelopers:id,name',
        'vnPublishers:id,name,language',
        'tmdbGenres:id,name',
        'tmdbKeywords:id,name',
        'tmdbProductionCompanies:id,name',
    ];

    protected $guarded = [];

    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (Media $media) {
            if ($media->type === 'doujin' && blank($media->list_status)) {
                $media->list_status = 'PLANNING';
            }
        });
    }

    public function anilistTags(): BelongsToMany
    {
        return $this->belongsToMany(AnilistTag::class, 'anilist_item_tag', 'media_id', 'tag_id');
    }

    public function anilistGenres(): BelongsToMany
    {
        return $this->belongsToMany(AnilistGenre::class, 'anilist_item_genre', 'media_id', 'genre_id');
    }

    public function anilistStudios(): BelongsToMany
    {
        return $this->belongsToMany(AnilistStudio::class, 'anilist_item_studio', 'media_id', 'studio_id');
    }

    public function anilistAuthors(): BelongsToMany
    {
        return $this->belongsToMany(AnilistAuthor::class, 'anilist_item_author', 'media_id', 'author_id');
    }

    public function doujinAuthors(): BelongsToMany
    {
        return $this->belongsToMany(DoujinAuthor::class, 'doujin_item_author', 'media_id', 'author_id');
    }

    public function doujinSeries(): BelongsTo
    {
        return $this->belongsTo(DoujinSeries::class);
    }

    public function doujinPublisher(): BelongsTo
    {
        return $this->belongsTo(DoujinPublisher::class);
    }

    public function doujinTags(): BelongsToMany
    {
        return $this->belongsToMany(DoujinTag::class, 'doujin_item_tag', 'media_id', 'tag_id')->orderBy('name');
    }

    public function doujinPrequels(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'doujin_relations', 'sequel_id', 'prequel_id')
            ->where('media.type', 'doujin')->orderBy('media.title_english')->orderBy('media.id');
    }

    public function doujinSequels(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'doujin_relations', 'prequel_id', 'sequel_id')
            ->where('media.type', 'doujin')->orderBy('media.title_english')->orderBy('media.id');
    }

    public function vnTags(): BelongsToMany
    {
        return $this->belongsToMany(VnTag::class, 'vn_item_tag', 'media_id', 'tag_id');
    }

    public function vnLanguages(): BelongsToMany
    {
        return $this->belongsToMany(VnLanguage::class, 'vn_item_language', 'media_id', 'language_id');
    }

    public function vnDevelopers(): BelongsToMany
    {
        return $this->belongsToMany(VnDeveloper::class, 'vn_item_developer', 'media_id', 'developer_id');
    }

    public function vnPublishers(): BelongsToMany
    {
        return $this->belongsToMany(VnPublisher::class, 'vn_item_publisher', 'media_id', 'publisher_id');
    }

    public function tmdbGenres(): BelongsToMany
    {
        return $this->belongsToMany(TmdbGenre::class, 'tmdb_item_genre', 'media_id', 'genre_id');
    }

    public function tmdbKeywords(): BelongsToMany
    {
        return $this->belongsToMany(TmdbKeyword::class, 'tmdb_item_keyword', 'media_id', 'keyword_id');
    }

    public function tmdbProductionCompanies(): BelongsToMany
    {
        return $this->belongsToMany(
            TmdbProductionCompany::class,
            'tmdb_item_production_company',
            'media_id',
            'production_company_id'
        );
    }

    public function archive(): HasOne
    {
        return $this->hasOne(MediaArchive::class);
    }

    public function refreshDoujinCover(): bool
    {
        if ($this->type !== 'doujin') {
            return false;
        }

        $firstChapter = Chapter::where('media_fk', $this->id)
            ->where('item_type', 'doujin')
            ->orderBy('chapter_number')
            ->orderBy('id')
            ->first(['id']);
        $coverPath = $firstChapter?->pages()
            ->orderBy('page_number')
            ->orderBy('id')
            ->value('file_path');

        if ($this->cover_url === $coverPath) {
            return false;
        }

        $this->cover_url = $coverPath;

        return $this->save();
    }

    public function metadataNamesFrom(string $relation): array
    {
        if (! $this->relationLoaded($relation)) {
            $this->load($relation);
        }

        return $this->{$relation}
            ->pluck('name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique(fn ($name) => mb_strtolower($name))
            ->values()
            ->all();
    }
}
