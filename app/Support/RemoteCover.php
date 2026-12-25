<?php

namespace App\Support;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class RemoteCover
{
    private const MAX_BYTES = 8 * 1024 * 1024;

    // Only the image paths used by the library's three catalog providers.
    public static function supports(string $url): bool
    {
        return (bool) preg_match(
            '~\Ahttps://(?:'
            .'s4\.anilist\.co/file/anilistcdn/media/(?:anime|manga)/cover/(?:large|medium)/[\w-]+'
            .'|t\.vndb\.org/cv/\d{2}/\d+'
            .'|image\.tmdb\.org/t/p/original/[\w-]+'
            .')\.(?:jpg|jpeg|png|webp)\z~',
            $url
        );
    }

    public static function download(string $url): ?string
    {
        if (! self::supports($url)) {
            return null;
        }

        try {
            $response = Http::withoutRedirecting()->connectTimeout(2)->timeout(5)
                ->withOptions(['stream' => true, 'read_timeout' => 3])
                ->get($url);

            if (! $response->ok() || (int) $response->header('Content-Length') > self::MAX_BYTES) {
                return null;
            }

            $bytes = Utils::copyToString($response->toPsrResponse()->getBody(), self::MAX_BYTES + 1);

            return strlen($bytes) <= self::MAX_BYTES ? $bytes : null;
        } catch (ConnectionException|\RuntimeException $e) {
            return null;
        }
    }
}
