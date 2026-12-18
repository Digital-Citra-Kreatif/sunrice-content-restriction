<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Http\Controllers;

use Sunrice\Admin\Support\FileStream;
use Sunrice\ContentRestriction\Models\ProtectedFile;
use Sunrice\ContentRestriction\ProtectedFiles;
use Sunrice\ContentRestriction\Restrictions;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The named download URL of a protected file. Guests and accounts
 * without one of the file's roles are refused (403) by the file's Rule
 * and the visitor's roles; an unknown uuid or a file missing from the
 * private disk is 404. Served with nosniff and private, no-store, and
 * streamed with readStream + stream_copy_to_stream (FileStream), never
 * fpassthru.
 *
 * @internal
 */
final class DownloadProtectedFileController
{
    public function __invoke(string $uuid, Restrictions $restrictions, ProtectedFiles $files): StreamedResponse
    {
        $file = ProtectedFile::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless($restrictions->allows($file->rule()), 403);

        $disk = $files->disk();
        abort_unless($disk->exists($file->path), 404);

        return FileStream::response($disk, $file->path, $file->filename, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
