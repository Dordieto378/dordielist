<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Support\Str;

class LibraryStats
{
    public static function summarize(iterable $counts, iterable $chapterCounts = []): array
    {
        $definitions = [
            'anime' => ['Anime', 'animes', 'Watching', 'Rewatching'],
            'manga' => ['Manga', 'mangas', 'Reading', 'Rereading'],
            'manhwa' => ['Manhwa', 'manhwas', 'Reading', 'Rereading'],
            'light_novel' => ['Light Novels', 'light-novels', 'Reading', 'Rereading'],
            'hentai' => ['Hentai', 'hentais', 'Watching', 'Rewatching'],
            'doujin' => ['Doujins', 'doujins'],
            'vn' => ['Visual Novels', 'visual-novel'],
            'movie' => ['Movies', 'movies', 'Watching', 'Rewatching'],
        ];
        $categories = [];

        foreach ($definitions as $type => $definition) {
            $labels = match ($type) {
                'vn' => [
                    'PLAYING' => 'Playing', 'FINISHED' => 'Finished', 'STALLED' => 'Stalled',
                    'DROPPED' => 'Dropped', 'WISHLIST' => 'Wishlist',
                ],
                'doujin' => Media::READING_LIST_OPTIONS,
                default => [
                    'CURRENT' => $definition[2], 'REPEATING' => $definition[3],
                    'COMPLETED' => 'Completed', 'PAUSED' => 'Paused',
                    'DROPPED' => 'Dropped', 'PLANNING' => 'Planning',
                ],
            };
            $content = self::contentFor($type);
            $lists = [];
            foreach ($labels as $status => $label) {
                $lists[$status] = ['label' => $label, 'count' => 0, 'filter' => $status ?: null, 'content' => $content];
            }
            $categories[$type] = [
                'label' => $definition[0], 'slug' => $definition[1], 'total' => 0, 'lists' => $lists, 'content' => $content,
            ];
        }

        foreach ($counts as $row) {
            if (! isset($categories[$row->type])) {
                continue;
            }
            $status = self::listStatus($row);
            $count = (int) $row->total;
            if (! isset($categories[$row->type]['lists'][$status])) {
                $categories[$row->type]['lists'][$status] = [
                    'label' => $status === '' ? 'Unlisted' : Str::headline(strtolower($status)),
                    'count' => 0,
                    'filter' => null,
                    'content' => self::contentFor($row->type),
                ];
            }
            $categories[$row->type]['lists'][$status]['count'] += $count;
            $categories[$row->type]['total'] += $count;
            if ($row->type !== 'doujin') {
                foreach ($categories[$row->type]['content'] as $unit => $metric) {
                    $value = $row->{$unit.'_total'} ?? null;
                    if ($value !== null) {
                        self::addContent($categories[$row->type], $status, $unit, (int) $value);
                    }
                }
            }
        }

        foreach ($chapterCounts as $row) {
            $status = self::listStatus($row);
            if ($row->type !== 'doujin' || ! isset($categories['doujin']['lists'][$status])) {
                continue;
            }
            foreach (['chapters', 'pages'] as $unit) {
                self::addContent($categories['doujin'], $status, $unit, (int) ($row->{$unit.'_total'} ?? 0));
            }
        }

        return $categories;
    }

    private static function listStatus(object $row): string
    {
        $status = strtoupper(trim((string) ($row->list_status ?? '')));

        return $row->type === 'doujin' && $status === '' ? 'PLANNING' : $status;
    }

    private static function contentFor(string $type): array
    {
        $units = match ($type) {
            'anime', 'hentai' => ['episodes'],
            'manga', 'light_novel' => ['volumes', 'chapters'],
            'manhwa' => ['chapters'],
            'doujin' => ['chapters', 'pages'],
            default => [],
        };
        $content = [];
        foreach ($units as $unit) {
            $content[$unit] = ['total' => 0, 'known' => $type === 'doujin'];
        }

        return $content;
    }

    private static function addContent(array &$category, string $status, string $unit, int $total): void
    {
        $category['content'][$unit]['total'] += $total;
        $category['content'][$unit]['known'] = true;
        $category['lists'][$status]['content'][$unit]['total'] += $total;
        $category['lists'][$status]['content'][$unit]['known'] = true;
    }
}
