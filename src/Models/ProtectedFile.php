<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Models;

use Illuminate\Database\Eloquent\Model;
use Sunrice\ContentRestriction\Rule;

/**
 * A file in private storage that only signed-in accounts may download
 * (with one of `roles`, or any account when `roles` is empty). Its bytes
 * live on the package's dedicated private disk at `path`, under its
 * `uuid`; the public media library is never read for these.
 *
 * @property int $id
 * @property string $uuid
 * @property string $path the path on the private disk, {uuid}/{filename}
 * @property string $filename the original name, sanitized
 * @property string $mime_type
 * @property int $size bytes
 * @property string|null $title
 * @property array<mixed>|null $roles role names (as stored: read them with roleNames())
 *
 * @api
 */
final class ProtectedFile extends Model
{
    protected $table = 'content_protected_files';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size' => 'integer', 'roles' => 'array'];
    }

    /** @return list<string> */
    public function roleNames(): array
    {
        return array_values(array_filter($this->roles ?? [], fn (mixed $role): bool => is_string($role) && $role !== ''));
    }

    /** Who may download it: signed-in accounts with one of its roles, or any account when there are none. Never guests. */
    public function rule(): Rule
    {
        return new Rule(true, $this->roleNames());
    }

    /** The stable named URL to link from rich text and templates. */
    public function url(): string
    {
        return route('content-restriction.files.download', ['uuid' => $this->uuid]);
    }
}
