<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Stores new attachments on the configured default disk and resolves legacy public/CDN files.
 * Callers validate the allowed file types before passing uploads here.
 */
class FileStorage
{
    public static function store(UploadedFile $file, string $folder): string
    {
        $filename = uniqid() . '_' . time() . '.' . strtolower($file->getClientOriginalExtension());

        $path = Storage::putFileAs($folder, $file, $filename);
        if (! $path) {
            throw new RuntimeException('The uploaded file could not be saved.');
        }

        return $path;
    }

    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }
        $path = self::normalizePath($path);
        $disk = self::diskFor($path);
        $configuredUrl = Storage::disk($disk)->getConfig()['url'] ?? null;
        if ($configuredUrl && parse_url($configuredUrl, PHP_URL_HOST) !== parse_url(config('app.url'), PHP_URL_HOST)) {
            return Storage::disk($disk)->url($path);
        }

        return in_array($disk, ['local', 'public'], true)
            ? route('files.public', ['path' => $path])
            : Storage::disk($disk)->url($path);
    }

    public static function delete(?string $path): void
    {
        if ($path && ! preg_match('~^https?://~i', $path)) {
            $path = self::normalizePath($path);
            Storage::disk(self::diskFor($path))->delete($path);
        }
    }

    /**
     * Duplicates an already-stored file under a new unique name in $folder — each resulting
     * attachment row then owns an independent file, so deleting one later never breaks the
     * other (e.g. PurchaseRequestReminder::markFulfilled() copying its attachments onto the
     * PurchaseRequest it creates, rather than having both rows point at the same stored file).
     */
    public static function copy(string $existingPath, string $folder): string
    {
        $filename = uniqid() . '_' . time() . '.' . strtolower(pathinfo($existingPath, PATHINFO_EXTENSION));
        $newPath  = trim($folder, '/') . '/' . $filename;

        $existingPath = self::normalizePath($existingPath);
        $stream = Storage::disk(self::diskFor($existingPath))->readStream($existingPath);
        if (! is_resource($stream)) {
            throw new RuntimeException('The source file could not be read.');
        }
        try {
            if (! Storage::put($newPath, $stream)) {
                throw new RuntimeException('The attachment could not be copied.');
            }
        } finally {
            fclose($stream);
        }

        return $newPath;
    }

    public static function normalizePath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        $path = preg_replace('~^(?:public/storage/|storage/app/public/|storage/)~', '', $path);
        if ($path === '' || preg_match('~(^|/)\.{1,2}(/|$)|[\x00:]~', $path)) {
            throw new \InvalidArgumentException('Invalid attachment path.');
        }

        return $path;
    }

    /** Resolve old local and CDN attachments even when the default upload disk has changed. */
    public static function diskFor(string $path): string
    {
        foreach (['public', 'local'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }
        $default = config('filesystems.default');
        if (in_array($default, ['local', 'public'], true) && config('filesystems.disks.bunnycdn.pull_zone')) {
            try {
                $key = 'attachment-bunny:'.sha1(config('filesystems.disks.bunnycdn.storage_zone').'|'.$path);
                if (Cache::remember($key, 300, fn () => Storage::disk('bunnycdn')->exists($path))) {
                    return 'bunnycdn';
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $default;
    }

    public static function contents(string $path): string
    {
        $path = self::normalizePath($path);

        return Storage::disk(self::diskFor($path))->get($path);
    }
}
