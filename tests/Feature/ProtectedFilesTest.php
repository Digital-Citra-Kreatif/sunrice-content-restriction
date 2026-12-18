<?php

declare(strict_types=1);

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Sunrice\Admin\Panel;
use Sunrice\ContentRestriction\Models\ProtectedFile;
use Sunrice\ContentRestriction\ProtectedFiles;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;
use Workbench\App\Models\User;

beforeEach(function () {
    Storage::fake(ProtectedFiles::diskName());
    Role::findOrCreate('premium', 'web');
});

/** A panel user with Panel::ACCESS and the permissions given. */
function fileStaff(string ...$permissions): User
{
    $user = siteUser(['name' => 'Rina', 'email' => uniqid().'@staff.test']);
    foreach ([Panel::ACCESS, ...$permissions] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }
    $user->givePermissionTo([Panel::ACCESS, ...$permissions]);

    return $user;
}

/** A PDF upload whose contents finfo reads as application/pdf. */
function pdfUpload(string $name = 'guide.pdf', ?string $bytes = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes ?? "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
}

it('gates the management page and its actions behind their permissions', function () {
    $this->get('/admin/content-restriction/files')->assertRedirect();
    $this->actingAs(fileStaff())->get('/admin/content-restriction/files')->assertForbidden();
    $this->actingAs(fileStaff('content-restriction.files.view'))->get('/admin/content-restriction/files')->assertOk();

    $this->actingAs(fileStaff('content-restriction.files.view'))
        ->post('/admin/content-restriction/files', ['file' => pdfUpload(), 'access' => 'members'])->assertForbidden();
    $this->actingAs(fileStaff('content-restriction.files.create'))
        ->post('/admin/content-restriction/files', ['file' => pdfUpload(), 'access' => 'members'])->assertSessionHasNoErrors();

    $file = ProtectedFile::query()->sole();
    $this->actingAs(fileStaff('content-restriction.files.view'))
        ->delete("/admin/content-restriction/files/{$file->id}")->assertForbidden();
    $this->actingAs(fileStaff('content-restriction.files.delete'))
        ->delete("/admin/content-restriction/files/{$file->id}")->assertSessionHasNoErrors();
    expect(ProtectedFile::query()->count())->toBe(0);
    Storage::disk(ProtectedFiles::diskName())->assertMissing($file->path);
});

it('uploads to the private disk at a uuid path, ignoring any path the request supplies', function () {
    $this->actingAs(fileStaff('content-restriction.files.create'))
        ->post('/admin/content-restriction/files', [
            'file' => pdfUpload(), 'title' => 'Member guide', 'access' => 'roles', 'roles' => ['premium'],
            'path' => '../../public/secret.txt',
        ])
        ->assertSessionHasNoErrors();

    $file = ProtectedFile::query()->sole();
    expect($file->uuid)->toMatch('/^[0-9a-f-]{36}$/')
        ->and($file->path)->toStartWith($file->uuid.'/')
        ->and($file->filename)->toBe('guide.pdf')
        ->and($file->mime_type)->toBe('application/pdf')
        ->and($file->roleNames())->toBe(['premium'])
        ->and($file->title)->toBe('Member guide');
    Storage::disk(ProtectedFiles::diskName())->assertExists($file->path);
    expect(Storage::disk(ProtectedFiles::diskName())->get($file->path))->toStartWith('%PDF-1.4');
});

it('refuses files outside the bounded types, size and roles', function () {
    $this->actingAs(fileStaff('content-restriction.files.create'));

    $this->post('/admin/content-restriction/files', ['file' => UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;'), 'access' => 'members'])
        ->assertSessionHasErrors('file');
    $this->post('/admin/content-restriction/files', ['file' => pdfUpload(), 'access' => 'roles', 'roles' => ['nobody']])
        ->assertSessionHasErrors('roles.0');

    config()->set('content-restriction.max_kilobytes', 1);
    $this->post('/admin/content-restriction/files', ['file' => pdfUpload('big.pdf', "%PDF-1.4\n".str_repeat('a', 2048)), 'access' => 'members'])
        ->assertSessionHasErrors('file');

    expect(ProtectedFile::query()->count())->toBe(0);
});

it('streams the exact bytes with private headers to accounts with a role, and blocks guests and wrong roles', function () {
    $bytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    $file = app(ProtectedFiles::class)->store(pdfUpload('guide.pdf', $bytes), ['premium'], 'Guide');

    $this->get($file->url())->assertForbidden();
    $this->actingAs(siteUser([], 'member'), 'account')->get($file->url())->assertForbidden();

    $response = $this->actingAs(siteUser(['email' => 'bo@example.com'], 'premium'), 'account')->get($file->url());
    $response->assertOk();
    expect($response->streamedContent())->toBe($bytes)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')->toContain('guide.pdf');
});

it('opens a file for any signed-in account when no role is chosen', function () {
    $file = app(ProtectedFiles::class)->store(pdfUpload(), [], null);

    $this->get($file->url())->assertForbidden();
    $this->actingAs(siteUser(), 'account')->get($file->url())->assertOk();
});

it('answers 404 for an unknown uuid and for bytes missing from the private disk', function () {
    $file = app(ProtectedFiles::class)->store(pdfUpload(), [], null);
    Storage::disk(ProtectedFiles::diskName())->delete($file->path);

    $this->actingAs(siteUser(), 'account')->get($file->url())->assertNotFound();
    $this->actingAs(siteUser(['email' => 'bo@example.com']), 'account')
        ->get(route('content-restriction.files.download', ['uuid' => (string) Str::uuid()]))->assertNotFound();
});

it('never serves files from the public disk or the media library', function () {
    Storage::fake('public');
    $uuid = (string) Str::uuid();
    Storage::disk('public')->put($uuid.'/secret.pdf', "%PDF-1.4\npublic\n");

    // No record in content_protected_files: the download route knows nothing of the public disk.
    $this->actingAs(siteUser(), 'account')
        ->get(route('content-restriction.files.download', ['uuid' => $uuid]))
        ->assertNotFound();
});

it('links the Protected files page from Settings → Restricted content', function () {
    expect(RestrictionSettings::cards(fileStaff()))->toBe([]);

    $cards = RestrictionSettings::cards(fileStaff('content-restriction.files.view'));
    expect($cards)->toHaveCount(1)
        ->and($cards[0]->toArray()['links'][0]['url'])->toBe(route('sunrice.admin.content-restriction.files.index'));
});

it('never widens selected roles to all members when the list is empty', function () {
    Storage::fake(ProtectedFiles::diskName());
    $this->actingAs(fileStaff('content-restriction.files.create'))
        ->post('/admin/content-restriction/files', ['file' => pdfUpload(), 'access' => 'roles'])
        ->assertSessionHasErrors('roles');
    expect(ProtectedFile::query()->count())->toBe(0);
});

it('does not publish a missing upload when the adapter returns false', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->once()->andReturn(false);
    $disk->shouldReceive('delete')->zeroOrMoreTimes()->andReturn(true);
    Storage::shouldReceive('disk')->with(ProtectedFiles::diskName())->andReturn($disk);
    expect(fn () => app(ProtectedFiles::class)->store(pdfUpload()))->toThrow(ValidationException::class);
    expect(ProtectedFile::query()->count())->toBe(0);
});

it('uses a full document visit from panel navigation and hides unavailable actions', function () {
    $url = route('sunrice.admin.content-restriction.files.index');
    $this->actingAs(fileStaff('content-restriction.files.view'));
    $this->get($url, ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', $url);
    $this->get($url)->assertOk()->assertDontSee('Upload a file');
});

it('uses the panel nonce for the responsive file manager', function () {
    Vite::useCspNonce();
    $response = $this->actingAs(fileStaff('content-restriction.files.view'))->get('/admin/content-restriction/files')->assertOk();
    $response->assertSee('nonce="'.Vite::cspNonce().'"', false);
});
