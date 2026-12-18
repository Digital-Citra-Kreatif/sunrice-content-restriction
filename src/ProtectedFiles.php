<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Sunrice\ContentRestriction\Models\ProtectedFile;

/**
 * Protected files: uploads kept on a dedicated private disk outside the
 * public root, at server-generated {uuid}/{filename} paths, downloaded
 * through the named route `content-restriction.files.download` only by
 * visitors the file's Rule allows.
 *
 * The service never takes a storage path from its caller: the path is
 * built from a fresh uuid and the sanitized original name, and the bytes
 * are read from the private disk only. The public media library's files
 * are not protected files and are never served here.
 *
 * @api
 */
final class ProtectedFiles
{
    public const DISK = 'content-restriction-private';

    /** @var list<string> the mime types accepted when the config lists none */
    private const DEFAULT_MIMES = [
        'application/pdf',
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'text/plain', 'text/csv',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /** The dedicated private disk. Registered by the service provider when the app hasn't defined it. */
    public function disk(): Filesystem
    {
        $name = self::diskName();
        if ($name === '0' || $name === 'public' || config("filesystems.disks.{$name}.visibility") === 'public') {
            throw new \LogicException('Protected files require a private disk.');
        }

        return Storage::disk($name);
    }

    public static function diskName(): string
    {
        $disk = config('content-restriction.disk');

        return is_string($disk) && $disk !== '' ? $disk : self::DISK;
    }

    /** @return list<string> the accepted mime types, checked against the file's contents */
    public static function mimes(): array
    {
        $mimes = config('content-restriction.mimes');
        if (! is_array($mimes)) {
            return self::DEFAULT_MIMES;
        }
        $out = array_values(array_filter($mimes, fn (mixed $mime): bool => is_string($mime) && $mime !== ''));

        return $out === [] ? self::DEFAULT_MIMES : $out;
    }

    public static function maxKilobytes(): int
    {
        $max = config('content-restriction.max_kilobytes');

        return is_int($max) && $max > 0 ? $max : 10240;
    }

    /**
     * Stores an upload on the private disk and records it. The mime type
     * is read from the file's contents and must be one of mimes(); the
     * size must fit maxKilobytes(). Roles are role names; none means any
     * signed-in account.
     *
     * @param  list<string>  $roles
     *
     * @throws ValidationException when the file is outside the bounds
     */
    public function store(UploadedFile $upload, array $roles = [], ?string $title = null): ProtectedFile
    {
        foreach ($roles as $role) {
            if (trim($role) === '') {
                throw ValidationException::withMessages(['roles' => 'Choose a valid role.']);
            }
        }
        $mime = $upload->getMimeType() ?? '';
        if (! in_array($mime, self::mimes(), true)) {
            throw ValidationException::withMessages(['file' => 'Only PDF, safe images and documents may be uploaded.']);
        }
        $size = $upload->getSize();
        if ($size === false || $size > self::maxKilobytes() * 1024) {
            throw ValidationException::withMessages(['file' => 'The file is too large.']);
        }
        $real = $upload->getRealPath();
        if ($real === false || ! is_file($real)) {
            throw ValidationException::withMessages(['file' => 'The file could not be read.']);
        }

        $uuid = (string) Str::uuid();
        $filename = self::safeFilename($upload->getClientOriginalName());
        $path = $uuid.'/'.$filename;
        $stream = fopen($real, 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be read.']);
        }
        $disk = $this->disk();
        try {
            if (! $disk->put($path, $stream, ['visibility' => 'private']) || $disk->size($path) !== $size) {
                throw ValidationException::withMessages(['file' => 'The private upload could not be saved.']);
            }

            return ProtectedFile::query()->create([
                'uuid' => $uuid,
                'path' => $path,
                'filename' => $filename,
                'mime_type' => $mime,
                'size' => $size,
                'title' => $title === null || trim($title) === '' ? null : mb_substr($title, 0, 255),
                'roles' => $roles,
            ]);
        } catch (\Throwable $error) {
            try {
                $disk->delete($path);
            } catch (\Throwable $cleanup) {
                report($cleanup);
            }
            throw $error;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** Removes the record and its bytes from the private disk. */
    public function delete(ProtectedFile $file): void
    {
        $disk = $this->disk();
        if ($disk->exists($file->path) && ! $disk->delete($file->path)) {
            throw ValidationException::withMessages(['file' => 'Deletion failed. Please retry.']);
        }
        $file->delete();
    }

    /**
     * The original name reduced to a safe basename: no directories, no
     * leading dots, bounded length. The uuid directory already keeps
     * uploads apart, so this only shapes the name inside it.
     */
    private static function safeFilename(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?? '';
        $name = trim($name, '.');
        $name = mb_substr($name, 0, 100);

        return $name === '' ? 'file' : $name;
    }
}
