<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Protected files</title>
    <style @if ($nonce = \Illuminate\Support\Facades\Vite::cspNonce()) nonce="{{ $nonce }}" @endif>
        body { font: 15px/1.5 system-ui, sans-serif; margin: 2rem auto; max-width: 60rem; padding: 0 1rem; color: #202725; }
        h1 { font-size: 1.4rem; }
        table { border-collapse: collapse; width: 100%; margin: 1rem 0 2rem; }
        th, td { text-align: left; padding: .4rem .6rem; border-bottom: 1px solid #e3e6e5; vertical-align: top; }
        code { font-size: .85em; word-break: break-all; }
        form.inline { display: inline; }
        .flash { background: #eef4ee; border: 1px solid #cfe0cf; padding: .6rem .8rem; margin: 1rem 0; }
        .errors { background: #fbf0f0; border: 1px solid #eccfcf; padding: .6rem .8rem; margin: 1rem 0; }
        fieldset { border: 1px solid #e3e6e5; margin: 1rem 0; padding: .8rem; }
        label { display: block; margin: .5rem 0 .2rem; }
        fieldset:has(input[name="access"][value="members"]:checked) .roles { display:none }
        .roles label { display: inline-block; margin-right: 1rem; }
        button { margin-top: .6rem; }
        .muted { color: #6b7472; font-size: .9em; }
        * { box-sizing: border-box }
        fieldset { min-width: 0; padding: 1.25rem; border-radius: .75rem }
        legend { font-weight: 600; padding: 0 .4rem }
        input { accent-color: #155646; font: inherit; max-width: 100% }
        input[type=text] { width: 100%; padding: .65rem; border: 1px solid #abbab6; border-radius: .4rem }
        button { font: inherit; font-weight: 600; min-height: 44px; padding: .5rem 1rem; color:white; background:#155646; border:0; border-radius:.45rem; cursor:pointer }
        .inline button { background: transparent; color: #a12924 }
        a { color: #155646 }
        .inventory { overflow-x:auto }
        td { overflow-wrap:anywhere; min-width: 6rem }
        td:nth-child(5) { min-width: 12rem }
        @media(max-width: 42rem) { body { margin-block: 1rem } fieldset { margin-inline: 0; padding: .8rem } }
        @media(max-width: 42rem) {
            table, tbody, tr { display: block }
            thead { position:absolute; clip-path:inset(100%); width:1px; height:1px; overflow:hidden }
            tr { padding-block:.6rem; border-top:1px solid #d7dfdd }
            td { display:grid; grid-template-columns: 6rem 1fr; gap:.5rem; padding:.25rem 0; border:0 }
            td::before { content:attr(data-label); color:#52645e; font-size:.88rem }
            td:first-child, td:last-child { display:block }
            td:first-child { font-weight:600 }
            td:first-child::before, td:last-child::before { display:none }
            .inline button { margin:0; padding-inline:0 }
        }
    </style>
</head>
<body>
    <h1>Protected files</h1>
    <p class="muted">
        Files in private storage, outside the public root. Only signed-in accounts download them,
        with one of the chosen roles or any account when none is chosen. Link them from rich text
        and templates with their stable URL. Manage restrictions in
        <a href="{{ route('sunrice.admin.settings.edit', ['section' => \Sunrice\ContentRestriction\Settings\RestrictionSettings::KEY]) }}">Settings → Restricted content</a>.
    </p>

    @if (session('success'))
        <p class="flash">{{ session('success') }}</p>
    @endif

    @if ($errors->any())
        <div class="errors">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @can('content-restriction.files.create')
    <form method="post" action="{{ route('sunrice.admin.content-restriction.files.store') }}" enctype="multipart/form-data">
        @csrf
        <fieldset>
            <legend>Upload a file</legend>
            <label for="file">File (PDF, safe images, documents; at most {{ \Sunrice\ContentRestriction\ProtectedFiles::maxKilobytes() / 1024 }} MB)</label>
            <input type="file" id="file" name="file" required>
            <label for="title">Title (optional)</label>
            <input type="text" id="title" name="title" maxlength="255" value="{{ old('title') }}">
            <label>Who may download it</label>
            <label><input type="radio" name="access" value="members" @checked(old('access', 'members') === 'members')> Any signed-in account</label>
            <label><input type="radio" name="access" value="roles" @checked(old('access') === 'roles')> Accounts with one of these roles</label>
            <div class="roles">
                @foreach ($roles as $name => $label)
                    <label><input type="checkbox" name="roles[]" value="{{ $name }}" @checked(in_array($name, (array) old('roles', []), true))> {{ $label }}</label>
                @endforeach
            </div>
            <button type="submit">Upload</button>
        </fieldset>
    </form>

    @endcan
    <div class="inventory">
    <table>
        <thead>
            <tr><th>File</th><th>Type</th><th>Size</th><th>Who may download</th><th>Stable URL</th><th></th></tr>
        </thead>
        <tbody>
            @forelse ($files as $file)
                <tr>
                    <td>{{ $file->title ?? $file->filename }}@if ($file->title)<br><span class="muted">{{ $file->filename }}</span>@endif</td>
                    <td data-label="Type">{{ $file->mime_type }}</td>
                    <td data-label="Size">{{ number_format($file->size / 1024, 1) }} KB</td>
                    <td data-label="Access">{{ $file->roleNames() === [] ? 'Any signed-in account' : implode(', ', $file->roleNames()) }}</td>
                    <td data-label="Stable URL"><code>{{ $file->url() }}</code></td>
                    <td>
                        @can('content-restriction.files.delete')
                        <form class="inline"  method="post" action="{{ route('sunrice.admin.content-restriction.files.destroy', ['file' => $file->id]) }}">
                            @csrf
                            @method('delete')
                            <button type="submit">Delete</button>
                        </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No files yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
</body>
</html>
