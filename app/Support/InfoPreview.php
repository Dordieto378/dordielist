<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\ImageManager;

final class InfoPreview
{
    private const COVER_WIDTHS = [360, 720, 1080];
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
        $key = 'info-preview:'.hash('sha256', ($this->file ?? $this->path).'|'.$this->version.'|'.$width);

        // Keep binary previews out of the application's database cache.
        $result = Cache::store('file')->remember($key, now()->addDays(30), function () use ($width) {
            // Read image data only on a cache miss, never while rendering HTML.
            if ($this->file === null) {
                $input = RemoteCover::download($this->path);
                if (! $input) {
                    return null;
                }
                $size = @getimagesizefromstring($input);
            } else {
                $input = $this->file;
                $size = @getimagesize($input);
            }

            if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
                || $size[0] * $size[1] > 32_000_000) {
                return null;
            }

            if ($size[0] <= $width) {
                // Avoid a second download when the provider already sent a small cover.
                return $this->file === null ? [$input, $size['mime']] : null;
            }

            try {
                $image = ImageManager::gd()->read($input)->scaleDown(width: $width);
            } catch (DecoderException) {
                // GD cannot decode some browser-supported formats, such as animated WebP.
                return null;
            }

            return [(string) $image->toWebp(quality: 100), 'image/webp'];
        });

        // Existing local thumbnails are cached as plain WebP bytes.
        return is_string($result) ? [$result, 'image/webp'] : $result;
    }
}
