<?php

namespace App\Console\Commands;

use App\Models\AnilistNotification;
use App\Models\Chapter;
use App\Models\ChapterPage;
use App\Models\CollectionItem;
use App\Models\Favorite;
use App\Models\Media;
use App\Support\InfoPreview;
use App\Support\RemoteCover;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CacheMediaPreviews extends Command
{
    protected $signature = 'media:cache-previews
        {scope=local-covers : local-covers, remote-covers, chapters or doujin-pages}
        {--workers=1 : Total partitions in this run}
        {--worker=0 : Partition number starting at zero}
        {--limit=0 : Maximum number of images in this partition, or zero for all}
        {--delay-ms=0 : Pause between images to share resources with the site}';

    protected $description = 'Prepare the responsive image cache for covers and thumbnails';

    public function handle(): int
    {
        $scope = $this->argument('scope');
        $workers = (int) $this->option('workers');
        $worker = (int) $this->option('worker');
        $limit = (int) $this->option('limit');
        $delay = (int) $this->option('delay-ms');
        if (!in_array($scope, ['local-covers', 'remote-covers', 'chapters', 'doujin-pages'], true)
            || $workers < 1 || $worker < 0 || $worker >= $workers || $delay < 0 || $limit < 0) {
            $this->error('Invalid scope, partition, delay, or limit.');

            return self::INVALID;
        }

        if (!function_exists('imagewebp')) {
            $this->error('PHP GD with WebP support is required to build the preview cache.');

            return self::FAILURE;
        }

        $stats = ['images'=>0, 'cached'=>0, 'generated'=>0, 'original'=>0, 'unavailable'=>0, 'skipped'=>0];
        $widths = in_array($scope, ['local-covers', 'remote-covers'], true) ? InfoPreview::WIDTHS : InfoPreview::COVER_WIDTHS;
        $seen = [];
        $this->info("Starting {$scope} partition {$worker} of {$workers}");
        foreach ($this->paths($scope) as $path) {
            $path = trim((string) $path);
            if ($path === '' || isset($seen[$path])) {
                continue;
            }
            if (in_array($scope, ['local-covers', 'remote-covers'], true)
                && RemoteCover::supports($path) !== ($scope === 'remote-covers')) {
                continue;
            }
            if (crc32($path) % $workers !== $worker) {
                continue;
            }
            $seen[$path] = true;
            $preview = InfoPreview::forImage($path);
            if ($preview === null) {
                $stats['skipped']++;
                continue;
            }
            $stats['images']++;
            foreach ($preview->warm($widths) as $status => $count) {
                $stats[$status] += $count;
            }
            if ($stats['images'] % 25 === 0) {
                $this->line('Progress '.json_encode($stats));
            }
            if ($limit > 0 && $stats['images'] >= $limit) {
                break;
            }
            if ($delay > 0) {
                usleep($delay * 1000);
            }
        }
        $this->info('Finished '.json_encode($stats));

        return $stats['unavailable'] ? self::FAILURE : self::SUCCESS;
    }

    private function paths(string $scope): iterable
    {
        if ($scope === 'doujin-pages') {
            foreach (ChapterPage::query()->whereIn('chapter_id', Chapter::select('id')->where('item_type', 'doujin'))
                ->select('id', 'file_path')->lazyById(1000) as $page) {
                yield $page->file_path;
            }

            return;
        }

        if ($scope === 'chapters') {
            $firstPage = ChapterPage::query()->select('file_path')->whereColumn('chapter_id', 'chapters.id')->orderBy('page_number')->orderBy('id')->limit(1);
            foreach (Chapter::query()->whereIn('item_type', ['manga', 'manhwa', 'light_novel'])
                ->select('id', 'thumbnail_path')->addSelect(['first_page_path'=>$firstPage])->lazyById(500) as $chapter) {
                yield $chapter->thumbnail_path ?: $chapter->first_page_path;
            }

            return;
        }

        foreach (Media::query()->select('id', 'cover_url', 'banner_url')->lazyByIdDesc(500) as $media) {
            yield $media->cover_url;
            if ($scope === 'remote-covers' && $media->banner_url) {
                yield $media->banner_url;
            }
        }

        $storage = rtrim(Storage::disk('public')->url(''), '/').'/';
        foreach ([CollectionItem::class, Favorite::class] as $model) {
            foreach ($model::query()->select('id', 'thumbnail_url')->whereNotNull('thumbnail_url')->lazyById(500) as $row) {
                $path = $row->thumbnail_url;
                if (str_starts_with($path, $storage)) {
                    $path = substr($path, strlen($storage));
                } elseif (str_starts_with($path, '/storage/')) {
                    $path = substr($path, strlen('/storage/'));
                }
                yield $path;
            }
        }

        if ($scope === 'remote-covers') {
            foreach (AnilistNotification::query()->select('id', 'image_url')->whereNotNull('image_url')->lazyById(500) as $row) {
                yield $row->image_url;
            }
        }
    }
}
