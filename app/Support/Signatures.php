<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Signature images: each user's own (on their profile) and those on
 * authorizations (IE Technical). They are kept on the private disk and only
 * served to signed-in users through the controllers' signature routes.
 */
final class Signatures
{
    public const DISK = 'local';

    /** Drawn on the page (PNG) or uploaded. Keep in step with signatureField.jsx. */
    public const EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    public const MAX_KB = 2048;

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /** Validation rules for an uploaded signature. */
    public static function rules(): array
    {
        return ['nullable', 'file', 'mimes:'.implode(',', self::EXTENSIONS), 'max:'.self::MAX_KB];
    }

    public static function messages(string $field = 'signature'): array
    {
        return [
            "{$field}.mimes" => 'The signature must be a PNG, JPG or WEBP image.',
            "{$field}.max" => 'The signature image must be 2 MB or smaller.',
        ];
    }

    /** Saves an uploaded signature in `directory`; returns its path. */
    public static function store(UploadedFile $file, string $directory): string
    {
        $path = $file->store($directory, self::DISK);

        if ($path === false) {
            throw new RuntimeException('Could not save the signature.');
        }

        return $path;
    }

    /**
     * Copies a saved signature into `directory`, so the copy stays as it is
     * when the original changes; returns the copy's path.
     */
    public static function copy(string $path, string $directory): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION) ?: 'png';
        $copy = $directory.'/'.Str::random(40).'.'.$extension;

        if (! self::disk()->copy($path, $copy)) {
            throw new RuntimeException('Could not copy the signature.');
        }

        return $copy;
    }

    public static function exists(?string $path): bool
    {
        return $path !== null && self::disk()->exists($path);
    }

    public static function delete(?string $path): void
    {
        if ($path !== null) {
            self::disk()->delete($path);
        }
    }

    /**
     * The URL a signature is served at, or null without one. Each signature
     * gets a new file name, so `v` makes browsers fetch a changed one.
     */
    public static function url(string $route, ?string $path): ?string
    {
        return $path === null ? null : $route.'?v='.substr(md5($path), 0, 12);
    }

    /** Shows the signature in the browser; 404 when there is none. */
    public static function response(?string $path): StreamedResponse
    {
        abort_unless(self::exists($path), 404, 'There is no signature.');

        $disk = self::disk();

        return $disk->response(
            $path,
            'signature.'.pathinfo($path, PATHINFO_EXTENSION),
            [
                'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => 'sandbox',
                'Cache-Control' => 'private, max-age=86400',
            ],
            'inline',
        );
    }
}
