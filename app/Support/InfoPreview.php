<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\ImageManager;

final class InfoPreview
{
    public const COVER_WIDTHS = [360, 720, 1080];
    private const ICON_WIDTHS = [96, 180, 360];
    public const WIDTHS = [96, 180, ...self::COVER_WIDTHS];

    private function __construct(
        private readonly string $path,
        private readonly ?string $file,
        public readonly string $version,
    ) {}

    // Cards can carry a storage path, a public URL, or a cached collection URL.
    public static function forImage(?string $src): ?self
    {
        if (! $src || RemoteCover::supports($src)) {
            return self::forPath($src);
        }

        $storage = rtrim(Storage::disk('public')->url(''), '/').'/';
        foreach ([$storage, '/storage/', 'storage/', rtrim(asset(''), '/').'/'] as $prefix) {
            if (str_starts_with($src, $prefix)) {
                $src = substr($src, strlen($prefix));
                break;
            }
        }

        return self::forPath($src) ?? (str_contains($src, '%') ? self::forPath(rawurldecode($src)) : null);
    }

    public static function forPath(?string $path): ?self
    {
        if (!$path || !function_exists('imagewebp')) {
            return null;
        }

        if (RemoteCover::supports($path)) {
            return new self($path, null, 'cdn');
        }

        if (config('filesystems.default') !== 'public' || str_starts_with($path, '/')
            || str_contains($path, ':') || str_contains($path, "\0") || str_contains($path, '\\')
            || in_array('..', explode('/', $path), true)
            || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return null;
        }

        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $file = realpath($disk->path($path));
        if (!$root || !$file || !str_starts_with($file, $root.DIRECTORY_SEPARATOR) || !is_file($file)) {
            return null;
        }

        return new self($path, $file, filemtime($file).'-'.filesize($file));
    }

    public function srcset(bool $small = false): string
    {
        $candidates = [];
        foreach ($small ? self::ICON_WIDTHS : self::COVER_WIDTHS as $width) {
            $url = URL::signedRoute('info.preview', [
                'width' => $width,
                'path' => $this->path,
                'v' => $this->version,
            ], absolute: false);
            $candidates[] = $url.' '.$width.'w';
        }

        return implode(', ', $candidates);
    }

    public function originalUrl(bool $encode = true): string
    {
        if ($this->file === null) {
            return $this->path;
        }

        $path = $encode ? implode('/', array_map('rawurlencode', explode('/', $this->path))) : $this->path;

        return Storage::disk('public')->url($path);
    }

    /** @return array{string, string}|null Image bytes and MIME type, or use the original URL. */
    public function render(int $width): ?array
    {
        $cache = Cache::store('file');
        $result = $cache->get($this->cacheKey($width));

        if ($result === null) {
            $result = iterator_to_array($this->generate([$width]))[$width] ?? null;
            if ($result !== null) {
                $cache->put($this->cacheKey($width), $result, now()->addDays(30));
            }
        }

        // Existing local thumbnails are cached as plain WebP bytes.
        return is_string($result) ? [$result, 'image/webp'] : ($result ?: null);
    }

    /** @param list<int> $widths */
    public function warm(array $widths): array
    {
        $cache = Cache::store('file');
        $missing = [];
        $counts = ['cached'=>0, 'generated'=>0, 'original'=>0, 'unavailable'=>0];
        foreach ($widths as $width) {
            if ($cache->get($this->cacheKey($width)) === null) {
                $missing[] = $width;
            } else {
                $counts['cached']++;
            }
        }

        if ($missing === []) {
            return $counts;
        }

        foreach ($this->generate($missing) as $width => $result) {
            if ($result === null || !$cache->put($this->cacheKey($width), $result, now()->addDays(30))) {
                $counts['unavailable']++;
            } else {
                $counts[$result === false ? 'original' : 'generated']++;
            }
        }

        return $counts;
    }

    private function cacheKey(int $width): string
    {
        return 'info-preview:'.hash('sha256', ($this->file ?? $this->path).'|'.$this->version.'|'.$width);
    }

    /**
     * Read each original once for all missing sizes. Use false for files that should
     * be served as-is and null for transient download failures so they can be retried.
     *
     * @param list<int> $widths
     * @return \Generator<int, array{string, string}|false|null>
     */
    private function generate(array $widths): \Generator
    {
        $input = $this->file ?? RemoteCover::download($this->path);
        if (!$input) {
            foreach ($widths as $width) {
                yield $width => null;
            }

            return;
        }

        $size = $this->file === null ? @getimagesizefromstring($input) : @getimagesize($input);
        $valid = $size && in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            && $size[0] * $size[1] <= 32_000_000;
        $original = $this->file === null && $valid ? [$input, $size['mime']] : false;
        $image = null;
        foreach ($widths as $width) {
            if (!$valid) {
                yield $width => false;
                continue;
            }

            if ($size[0] <= $width) {
                yield $width => $original;
                continue;
            }

            try {
                $image ??= ImageManager::gd()->read($input);
                $preview = count($widths) === 1 ? $image : clone $image;
                yield $width => [(string) $preview->scaleDown(width: $width)->toWebp(quality: 100), 'image/webp'];
                unset($preview);
            } catch (DecoderException) {
                // GD cannot decode some browser-supported formats, such as animated WebP.
                $valid = false;
                yield $width => false;
            }
        }
    }
}
