<?php

namespace App\Console\Commands;

use App\Models\Chapter;
use App\Models\Media;
use App\Support\DoujinChapterSplitter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class SplitDoujinChapters extends Command
{
    protected $signature = 'doujin:split-chapters {mediaId?} {--dry-run : Preview without changing records or files}';

    protected $description = 'Turn multi-chapter doujins into independent items with prequel/sequel relationships.';

    public function handle(DoujinChapterSplitter $splitter): int
    {
        $items = Media::where('type', 'doujin')->whereIn('id', Chapter::query()
            ->select('media_fk')->where('item_type', 'doujin')
            ->groupBy('media_fk')->havingRaw('COUNT(*) > 1'))
            ->when($this->argument('mediaId'), fn ($query, $id) => $query->where('id', $id))
            ->orderBy('id')->get();
        $ids = $items->modelKeys();
        $chapters = DB::table('chapters')->whereIn('media_fk', $ids)->get();
        $this->info($items->count().' series; '.$chapters->count().' chapters; '.($chapters->count() - $items->count()).' additional items.');
        if ($this->option('dry-run') || $items->isEmpty()) {
            return self::SUCCESS;
        }

        $snapshot = ['created_at' => now()->toIso8601String(), 'tables' => [
            'media' => $items->map(fn ($item) => $item->getAttributes())->all(),
            'chapters' => $chapters->all(),
            'chapter_pages' => DB::table('chapter_pages')->whereIn('chapter_id', $chapters->pluck('id'))->get()->all(),
            'doujin_item_author' => DB::table('doujin_item_author')->whereIn('media_id', $ids)->get()->all(),
            'doujin_item_tag' => DB::table('doujin_item_tag')->whereIn('media_id', $ids)->get()->all(),
            'collection_items' => DB::table('collection_items')->where('item_type', 'doujins')->whereIn('item_id', $ids)->get()->all(),
            'favorites' => DB::table('favorites')->where('favoritable_type', 'doujins')->whereIn('favoritable_id', $ids)->get()->all(),
            'reading_progress' => DB::table('reading_progress')->whereIn('media_id', $ids)->get()->all(),
            'reading_bookmarks' => DB::table('reading_bookmarks')->whereIn('media_id', $ids)->get()->all(),
            'doujin_series' => DB::table('doujin_series')->get()->all(),
            'doujin_relations' => DB::table('doujin_relations')->whereIn('prequel_id', $ids)->orWhereIn('sequel_id', $ids)->get()->all(),
        ]];
        $directory = storage_path('app/backups');
        File::ensureDirectoryExists($directory);
        $backupPath = $directory.'/doujin-split-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.json';
        $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($backupPath, $json, LOCK_EX) !== strlen($json)) {
            throw new RuntimeException('Could not write the backup; no chapters were split.');
        }
        $this->line('Backup: '.$backupPath);

        $created = 0;
        foreach ($items as $index => $media) {
            $created += $splitter->split($media);
            $this->line(($index + 1).'/'.$items->count().' converted (source '.$media->id.').');
        }
        $this->info('Created '.$created.' independent items.');

        return self::SUCCESS;
    }
}
