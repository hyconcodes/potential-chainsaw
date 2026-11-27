<?php

namespace App\Services;

use App\Enums\MediaStatus;
use App\Enums\MediaType;
use App\Jobs\ScanMedia;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

class MediaService
{
    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    /**
     * Store an uploaded profile photo or video on the private disk.
     */
    public function store(User $user, UploadedFile $file, MediaType $type): Media
    {
        $disk = (string) config('media.disk');

        $path = $file->store('media/'.$user->getKey(), $disk);

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('The upload could not be stored.');
        }

        $media = Media::create([
            'user_id' => $user->getKey(),
            'type' => $type,
            'is_profile_picture' => false,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'status' => MediaStatus::Approved,
            'requires_review' => false,
            'sort_order' => (int) $user->media()->max('sort_order') + 1,
        ]);

        ScanMedia::dispatch($media)->onQueue((string) config('media.scan_queue'));

        return $media;
    }

    /**
     * Mark one of the member's photos as their profile picture.
     */
    public function setProfilePicture(User $user, Media $media): void
    {
        if (! $media->isPhoto() || $media->user_id !== $user->getKey()) {
            throw new InvalidArgumentException('That photo cannot be the profile picture.');
        }

        DB::transaction(function () use ($user, $media): void {
            $user->media()->where('is_profile_picture', true)->update([
                'is_profile_picture' => false,
            ]);

            $media->forceFill(['is_profile_picture' => true])->save();
        });
    }

    /**
     * Delete the stored file and the row. If it was the profile picture, the
     * next photo takes over so the member is never left without an avatar.
     */
    public function delete(User $user, Media $media): void
    {
        if ($media->user_id !== $user->getKey()) {
            throw new InvalidArgumentException('That file does not belong to this member.');
        }

        Storage::disk($media->disk)->delete($media->path);

        $wasProfilePicture = $media->is_profile_picture;

        $media->delete();

        if ($wasProfilePicture) {
            $replacement = $user->media()
                ->where('type', MediaType::Photo)
                ->where('status', MediaStatus::Approved)
                ->whereDoesntHave('posts')
                ->orderBy('sort_order')
                ->first();

            if ($replacement !== null) {
                $this->setProfilePicture($user, $replacement);
            }
        }
    }

    public function maxPhotos(): int
    {
        return (int) $this->settings->get('max_photos');
    }

    public function maxVideos(): int
    {
        return (int) $this->settings->get('max_videos');
    }

    public function maxPhotoKilobytes(): int
    {
        return max(1, (int) $this->settings->get('max_photo_mb')) * 1024;
    }

    public function maxVideoKilobytes(): int
    {
        return max(1, (int) $this->settings->get('max_video_mb')) * 1024;
    }
}
