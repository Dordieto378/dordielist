<?php

namespace App\Support;

use App\Models\Chapter;
use App\Models\ChapterPage;
use App\Models\CollectionItem;
use App\Models\DoujinSeries;
use App\Models\Favorite;
use App\Models\Media;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DoujinChapterSplitter
{
    /** Keep chapter/page IDs so saved reading positions survive the split. */
    public function split(Media $media, array $sequels = []): int
    {
        if ($media->type !== 'doujin') {
            return 0;
        }

        $moves = [];
        $disk = Storage::disk('public');

        try {
            return DB::transaction(function () use ($media, $disk, $sequels, &$moves) {
                $source = Media::with(['doujinAuthors', 'doujinTags'])->lockForUpdate()->findOrFail($media->id);
                $chapters = Chapter::with(['pages' => fn ($query) => $query->orderBy('page_number')->orderBy('id')])
                    ->where('media_fk', $source->id)->where('item_type', 'doujin')
                    ->orderBy('chapter_number')->orderBy('id')->lockForUpdate()->get();
                if ($chapters->count() < 2) {
                    if ($sequels !== []) {
                        $source->doujinSequels()->syncWithoutDetaching($sequels);
                    }
                    return 0;
                }

                $wasSeriesEntry = $source->doujin_series_id !== null;
                $series = $source->doujinSeries ?? DoujinSeries::create([
                    'title' => $source->title_english ?: ($source->slug ?: 'No Title'),
                ]);
                $favorites = Favorite::where('favoritable_type', 'doujins')->where('favoritable_id', $source->id)->get();
                $collections = CollectionItem::where('item_type', 'doujins')->where('item_id', $source->id)->get();
                $entryIds = [];

                foreach ($chapters as $index => $chapter) {
                    $entry = $index === 0 ? $source : $source->replicate(['slug', 'source_id']);
                    $number = $chapter->chapter_number ?? $index + 1;
                    $displayNumber = rtrim(rtrim(number_format((float) $number, 2, '.', ''), '0'), '.');
                    $title = Str::limit($series->title, 230, '').' - Chapter '.$displayNumber;
                    if ($index > 0) {
                        $entry->slug = Str::limit(Str::slug($title), 230, '').'-'.Str::lower(Str::random(10));
                    }
                    if ($index > 0 || ! $wasSeriesEntry) {
                        $entry->title_english = $title;
                    }
                    $entry->doujin_series_id = $series->id;
                    $entry->doujin_sequence = $number;
                    $entry->chapters_cnt = 1;
                    $entry->save();
                    $entryIds[] = $entry->id;

                    if ($index > 0) {
                        $this->moveChapter($chapter, $entry, $disk, $moves);
                        $entry->doujinAuthors()->sync($source->doujinAuthors->modelKeys());
                        $entry->doujinTags()->sync($source->doujinTags->modelKeys());
                        $chapter->update(['media_fk' => $entry->id, 'item_id' => $entry->id]);
                        foreach (['reading_progress', 'reading_bookmarks'] as $table) {
                            DB::table($table)->where('chapter_id', $chapter->id)->update(['media_id' => $entry->id]);
                        }
                    }

                    $entry->cover_url = $chapter->pages->first()?->file_path;
                    $entry->save();
                    $coverUrl = $entry->cover_url ? Storage::url($entry->cover_url) : null;
                    foreach ($favorites as $favorite) {
                        $copy = $index === 0 ? $favorite : $favorite->replicate();
                        $copy->fill(['favoritable_id' => $entry->id, 'title' => $entry->title_english, 'thumbnail_url' => $coverUrl])->save();
                    }
                    foreach ($collections as $collection) {
                        $copy = $index === 0 ? $collection : $collection->replicate();
                        $copy->fill(['item_id' => $entry->id, 'title' => $entry->title_english, 'thumbnail_url' => $coverUrl])->save();
                    }
                }

                for ($index = 1; $index < count($entryIds); $index++) {
                    DB::table('doujin_relations')->insertOrIgnore([
                        'prequel_id' => $entryIds[$index - 1], 'sequel_id' => $entryIds[$index],
                    ]);
                }

                if ($sequels !== []) {
                    $entry->doujinSequels()->syncWithoutDetaching($sequels);
                }

                return $chapters->count() - 1;
            });
        } catch (Throwable $exception) {
            foreach (array_reverse($moves) as [$source, $destination]) {
                if (! $disk->move($destination, $source)) {
                    throw new RuntimeException('Could not restore a moved chapter directory after the split failed.', 0, $exception);
                }
            }
            throw $exception;
        }
    }

    private function moveChapter(Chapter $chapter, Media $entry, FilesystemAdapter $disk, array &$moves): void
    {
        if ($chapter->pages->isEmpty()) {
            return;
        }

        $directory = str_replace('\\', '/', dirname($chapter->pages->first()->file_path));
        $prefix = $directory.'/';
        if (! str_starts_with($directory, 'doujin/') || in_array('..', explode('/', $directory), true)
            || $chapter->pages->contains(fn ($page) => ! str_starts_with($page->file_path, $prefix))) {
            throw new RuntimeException('Chapter pages must be stored together inside the doujin directory.');
        }
        $shared = ChapterPage::where('chapter_id', '!=', $chapter->id)
            ->where('file_path', 'like', $prefix.'%')->pluck('file_path')
            ->contains(fn ($path) => str_starts_with($path, $prefix));
        if ($shared) {
            throw new RuntimeException('Cannot move a chapter directory shared with another chapter.');
        }

        $destination = 'doujin/'.$entry->id.'/'.basename($directory);
        if ($disk->exists($destination)) {
            throw new RuntimeException('The destination chapter directory already exists.');
        }
        if ($disk->directoryExists($directory)) {
            $resolved = str_replace('\\', '/', realpath($disk->path($directory)) ?: '');
            $root = rtrim(str_replace('\\', '/', realpath($disk->path('doujin')) ?: ''), '/');
            if ($root === '' || ! str_starts_with(strtolower($resolved), strtolower($root).'/')) {
                throw new RuntimeException('The chapter directory resolves outside doujin storage.');
            }
            if (! $disk->move($directory, $destination)) {
                throw new RuntimeException('Could not move the chapter directory.');
            }
            $moves[] = [$directory, $destination];
        }

        foreach ($chapter->pages as $page) {
            $page->file_path = $destination.'/'.substr($page->file_path, strlen($prefix));
            $page->save();
        }
        if ($chapter->thumbnail_path && str_starts_with($chapter->thumbnail_path, $prefix)) {
            $chapter->thumbnail_path = $destination.'/'.substr($chapter->thumbnail_path, strlen($prefix));
            $chapter->save();
        }
    }
}
