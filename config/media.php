<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Member media
    |--------------------------------------------------------------------------
    |
    | Originals always live on a private disk. In production point MEDIA_DISK
    | at the private R2 disk; the app serves every file through an authorised
    | route so a raw path is never rendered.
    |
    */

    'disk' => env('MEDIA_DISK', 'local'),

    'scan_queue' => env('MEDIA_SCAN_QUEUE', 'default'),

];
