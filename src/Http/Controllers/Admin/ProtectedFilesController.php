<?php

declare(strict_types=1);

namespace Sunrice\ContentRestriction\Http\Controllers\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule as ValidationRule;
use Sunrice\ContentRestriction\Models\ProtectedFile;
use Sunrice\ContentRestriction\ProtectedFiles;
use Sunrice\ContentRestriction\Settings\RestrictionSettings;

/**
 * The Protected files page in the panel: list, upload and delete. Every
 * route is behind its permission (content-restriction.files.*) on top of
 * the panel's own sign-in; the upload is bounded to ProtectedFiles'
 * mime types and size, and takes no storage path from the request.
 *
 * @internal
 */
final class ProtectedFilesController
{
    public function index(Request $request): View|Response
    {
        if ($request->header('X-Inertia')) {
            return response('', 409)->header('X-Inertia-Location', route('sunrice.admin.content-restriction.files.index'));
        }

        return view('content-restriction::files', [
            'files' => ProtectedFile::query()->orderByDesc('id')->get(),
            'roles' => RestrictionSettings::roleOptions(),
        ]);
    }

    public function store(Request $request, ProtectedFiles $files): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:'.ProtectedFiles::maxKilobytes(), 'mimetypes:'.implode(',', ProtectedFiles::mimes())],
            'title' => ['nullable', 'string', 'max:255'],
            'access' => ['required', 'in:members,roles'],
            'roles' => ['required_if:access,roles', 'array'],
            'roles.*' => ['required', 'string', ValidationRule::in(array_keys(RestrictionSettings::roleOptions()))],
        ]);

        $upload = $validated['file'] ?? null;
        abort_unless($upload instanceof UploadedFile, 422);

        $chosen = $validated['access'] === 'roles' && is_array($validated['roles'] ?? null)
            ? array_values(array_filter($validated['roles'], is_string(...)))
            : [];
        $title = $validated['title'] ?? null;
        $files->store($upload, $chosen, is_string($title) ? $title : null);

        return back()->with('success', 'The file was uploaded to private storage.');
    }

    public function destroy(ProtectedFile $file, ProtectedFiles $files): RedirectResponse
    {
        $files->delete($file);

        return back()->with('success', 'The file was deleted.');
    }
}
