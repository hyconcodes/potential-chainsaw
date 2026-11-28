<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Support\MediaVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class MediaController extends Controller
{
    public function __invoke(Request $request, Media $media, MediaVisibility $visibility): Response
    {
        $viewer = $request->user();
        $owner = $media->user;

        abort_if($owner === null, 404);

        $isOwner = $viewer !== null && $viewer->is($owner);
        $isAdmin = $viewer !== null && $viewer->isAdmin();

        abort_unless(
            $isOwner || $isAdmin || ($media->isApproved() && $visibility->canView($viewer, $owner)),
            403,
        );

        $disk = Storage::disk($media->disk);

        abort_unless($disk->exists($media->path), 404);

        return $disk->response($media->path, $media->original_name, [
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
