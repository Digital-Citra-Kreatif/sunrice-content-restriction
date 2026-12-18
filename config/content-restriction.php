<?php

declare(strict_types=1);

return [
    /*
    | The dedicated private disk for protected files, outside the public
    | root. Registered by the service provider when the app hasn't defined
    | it; point 'disk' at a disk of your own to change it. Files live at
    | {uuid}/{filename}, never at a path a client supplies.
    */
    'disk' => 'content-restriction-private',

    'root' => storage_path('app/content-restriction'),

    /*
    | Upload bounds: kilobytes, and the mime types accepted (checked
    | against the file's contents, not its extension). PDFs, safe images
    | and documents only.
    */
    'max_kilobytes' => 10240,

    'mimes' => [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'text/plain',
        'text/csv',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ],
];
