<?php

use App\Enums\Gender;
use App\Enums\MediaType;
use App\Models\Media;
use App\Models\School;
use App\Services\MediaService;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::onboarding')] #[Title('Set up your profile')] class extends Component
{
    use WithFileUploads;

    public int $step = 1;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $photoUploads = [];

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $videoUploads = [];

    public string $bio = '';

    public ?int $schoolId = null;

    public string $department = '';

    public string $level = '';

    public string $relationshipGoal = '';

    public ?int $heightCm = null;

    public string $religion = '';

    public string $smoking = '';

    public string $drinking = '';

    /** @var array<int, string> */
    public array $interests = [];

    /** @var array<int, string> */
    public array $traits = [];

    /** @var array<int, string> */
    public array $languages = [];

    public string $interestedIn = '';

    public ?float $lat = null;

    public ?float $lng = null;

    public string $city = '';

    public string $state = '';

    public bool $locationDenied = false;

    public function mount(): void
    {
        $user = auth()->user();

        if ($user->isAdmin()) {
            $this->redirect(route('admin.dashboard'), navigate: true);

            return;
        }

        $profile = $user->profile;

        if ($profile === null) {
            abort(403, 'This account has no profile to complete.');
        }

        if ($profile->isOnboarded()) {
            $this->redirect(route('home'), navigate: true);

            return;
        }

        $this->bio = (string) ($profile->bio ?? '');
        $this->schoolId = $profile->school_id;
        $this->department = (string) ($profile->department ?? '');
        $this->level = (string) ($profile->level ?? '');
        $this->interestedIn = $profile->interested_in?->value ?? '';
        $this->city = (string) ($profile->city ?? '');
        $this->state = (string) ($profile->state ?? '');
        $this->lat = $profile->lat !== null ? (float) $profile->lat : null;
        $this->lng = $profile->lng !== null ? (float) $profile->lng : null;

        $details = $profile->details ?? [];

        $this->relationshipGoal = (string) ($details['relationship_goal'] ?? '');
        $this->heightCm = isset($details['height_cm']) ? (int) $details['height_cm'] : null;
        $this->religion = (string) ($details['religion'] ?? '');
        $this->smoking = (string) ($details['smoking'] ?? '');
        $this->drinking = (string) ($details['drinking'] ?? '');
        $this->interests = array_values($details['interests'] ?? []);
        $this->traits = array_values($details['traits'] ?? []);
        $this->languages = array_values($details['languages'] ?? []);
    }

    /**
     * @return Collection<int, School>
     */
    #[Computed]
    public function schools(): Collection
    {
        return School::query()->active()->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Media>
     */
    #[Computed]
    public function photos(): Collection
    {
        return auth()->user()->media()
            ->where('type', MediaType::Photo)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Media>
     */
    #[Computed]
    public function videos(): Collection
    {
        return auth()->user()->media()
            ->where('type', MediaType::Video)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function next(): void
    {
        $this->resetValidation();

        match ($this->step) {
            1 => $this->saveMediaStep(),
            2 => $this->saveAbout(),
            3 => $this->saveDetails(),
            4 => $this->savePreference(),
            default => null,
        };
    }

    public function back(): void
    {
        if ($this->step <= 1) {
            return;
        }

        $this->resetValidation();

        $this->step = max(1, $this->step - 1);
    }

    public function uploadMedia(MediaService $media): void
    {
        $this->validate([
            'photoUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.$media->maxPhotoKilobytes()],
            'videoUploads.*' => ['file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:'.$media->maxVideoKilobytes()],
        ]);

        $user = auth()->user();

        $photoCount = $this->photos->count();
        $videoCount = $this->videos->count();

        if ($photoCount + count($this->photoUploads) > $media->maxPhotos()) {
            $this->addError('photoUploads', 'You can add up to '.$media->maxPhotos().' photos.');

            return;
        }

        if ($videoCount + count($this->videoUploads) > $media->maxVideos()) {
            $this->addError('videoUploads', 'You can add up to '.$media->maxVideos().' videos.');

            return;
        }

        $stored = [];

        foreach ($this->photoUploads as $file) {
            $stored[] = $media->store($user, $file, MediaType::Photo);
        }

        foreach ($this->videoUploads as $file) {
            $media->store($user, $file, MediaType::Video);
        }

        $this->reset('photoUploads', 'videoUploads');
        unset($this->photos, $this->videos);

        if (count($stored) > 0 && $user->media()->where('is_profile_picture', true)->doesntExist()) {
            $media->setProfilePicture($user, $stored[0]);
        }

        $this->dispatch('toast', message: 'Uploaded. You can change your profile picture below.');
    }

    public function setProfilePicture(int $mediaId, MediaService $media): void
    {
        $item = Media::query()->whereKey($mediaId)->firstOrFail();

        $media->setProfilePicture(auth()->user(), $item);

        unset($this->photos);

        $this->dispatch('toast', message: 'Profile picture updated.');
    }

    public function removeMedia(int $mediaId, MediaService $media): void
    {
        $item = Media::query()->whereKey($mediaId)->firstOrFail();

        $media->delete(auth()->user(), $item);

        unset($this->photos, $this->videos);

        $this->dispatch('toast', message: 'Removed.');
    }

    public function saveMediaStep(): void
    {
        if (auth()->user()->media()->where('is_profile_picture', true)->doesntExist()) {
            $this->addError('photoUploads', 'Add at least one photo so people can recognise you.');

            return;
        }

        $this->step = 2;
    }

    public function saveAbout(): void
    {
        $this->validate([
            'bio' => ['nullable', 'string', 'max:'.config('profile.bio_max')],
            'schoolId' => ['required', 'integer', Rule::exists('schools', 'id')->where('is_active', true)],
            'department' => ['required', 'string', 'max:120'],
            'level' => ['required', Rule::in(config('profile.levels'))],
        ], [
            'schoolId.required' => 'Choose your school.',
        ]);

        $this->profile()->update([
            'bio' => $this->bio !== '' ? $this->bio : null,
            'school_id' => $this->schoolId,
            'department' => $this->department,
            'level' => $this->level,
        ]);

        $this->step = 3;
    }

    public function saveDetails(): void
    {
        $this->validate([
            'relationshipGoal' => ['required', Rule::in(config('profile.relationship_goals'))],
            'heightCm' => ['nullable', 'integer', 'between:'.config('profile.height_cm.min').','.config('profile.height_cm.max')],
            'religion' => ['nullable', 'string', 'max:40'],
            'smoking' => ['nullable', Rule::in(config('profile.smoking'))],
            'drinking' => ['nullable', Rule::in(config('profile.drinking'))],
            'interests' => ['array', 'max:'.config('profile.interests_max')],
            'interests.*' => [Rule::in(config('profile.interests'))],
            'traits' => ['array', 'max:'.config('profile.traits_max')],
            'traits.*' => [Rule::in(config('profile.traits'))],
            'languages' => ['array', 'max:'.config('profile.languages_max')],
            'languages.*' => [Rule::in(config('profile.languages'))],
        ]);

        $this->profile()->update([
            'details' => [
                'relationship_goal' => $this->relationshipGoal,
                'height_cm' => $this->heightCm,
                'religion' => $this->religion !== '' ? $this->religion : null,
                'smoking' => $this->smoking !== '' ? $this->smoking : null,
                'drinking' => $this->drinking !== '' ? $this->drinking : null,
                'interests' => array_values($this->interests),
                'traits' => array_values($this->traits),
                'languages' => array_values($this->languages),
            ],
        ]);

        $this->step = 4;
    }

    public function savePreference(): void
    {
        $this->validate([
            'interestedIn' => ['required', Rule::enum(Gender::class)],
        ], [
            'interestedIn.required' => 'Choose who you want to see.',
        ]);

        $this->profile()->update(['interested_in' => $this->interestedIn]);

        $this->step = 5;
    }

    public function finish(): void
    {
        $profile = $this->profile();

        $details = $profile->details ?? [];

        $incomplete = $profile->school_id === null
            || $profile->department === null
            || $profile->level === null
            || $profile->interested_in === null
            || blank($details['relationship_goal'] ?? null)
            || auth()->user()->media()->where('is_profile_picture', true)->doesntExist();

        if ($incomplete) {
            $this->addError('finish', 'Finish the earlier steps before saving your location.');

            return;
        }

        $this->validate([
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', Rule::in(config('profile.states'))],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ], [
            'city.required' => 'Add your city so people know roughly where you are.',
            'state.required' => 'Choose your state.',
        ]);

        $profile->update([
            'city' => $this->city,
            'state' => $this->state,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'onboarded_at' => now(),
        ]);

        $this->redirect(route('home'), navigate: true);
    }

    public function captureLocation(float $lat, float $lng): void
    {
        $this->lat = $lat;
        $this->lng = $lng;
        $this->locationDenied = false;

        $this->dispatch('toast', message: 'Location added. Others only see rounded kilometres.');
    }

    public function markLocationDenied(): void
    {
        $this->locationDenied = true;

        $this->dispatch('toast', message: 'No problem. Pick your city instead.');
    }

    public function toggleOption(string $property, string $value): void
    {
        $allowed = match ($property) {
            'interests' => config('profile.interests'),
            'traits' => config('profile.traits'),
            'languages' => config('profile.languages'),
            default => [],
        };

        if (! in_array($value, $allowed, true)) {
            return;
        }

        $max = match ($property) {
            'interests' => (int) config('profile.interests_max'),
            'traits' => (int) config('profile.traits_max'),
            'languages' => (int) config('profile.languages_max'),
            default => 0,
        };

        $values = $this->{$property};

        if (in_array($value, $values, true)) {
            $values = array_values(array_diff($values, [$value]));
        } elseif (count($values) < $max) {
            $values[] = $value;
        }

        $this->{$property} = $values;
    }

    public function profile(): \App\Models\Profile
    {
        return auth()->user()->profile;
    }
};
?>

@php
    $progress = 5;
@endphp

<div
    class="flex min-h-dvh flex-col"
    x-data="{
        uploading: false,
        progress: 0,
        pending: 0,
        active: '',
        begin(kind, files) {
            this.active = kind;
            this.pending = files;
            this.progress = 0;
            this.uploading = true;
        },
        advance(value) {
            this.progress = value;
        },
        complete() {
            this.uploading = false;
            this.progress = 100;
        },
        fail() {
            this.uploading = false;
        },
    }"
    x-on:livewire-upload-start="uploading = true"
    x-on:livewire-upload-progress="advance($event.detail.progress)"
    x-on:livewire-upload-finish="complete()"
    x-on:livewire-upload-error="fail()"
    x-on:livewire-upload-cancel="fail()"
>
    <header class="px-6 pt-safe">
        <div class="flex h-14 items-center justify-between">
            @if ($step > 1)
                <button type="button" class="icon-btn" wire:click="back" aria-label="Go back">
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m15 5-7 7 7 7" />
                    </svg>
                </button>
            @else
                <span class="size-[42px]" aria-hidden="true"></span>
            @endif

            <x-brand-mark :size="30" />

            <span class="w-[42px] text-right text-[13px] font-semibold text-muted">{{ min($step, $progress) }}/{{ $progress }}</span>
        </div>

        <div class="mt-2 flex gap-1.5" aria-hidden="true">
            @for ($i = 1; $i <= $progress; $i++)
                <span @class(['h-1.5 flex-1 rounded-pill', 'bg-accent' => $i <= $step, 'bg-chip' => $i > $step])></span>
            @endfor
        </div>
    </header>

    <main class="flex-1 px-6 pb-32 pt-8">
        @if ($step === 1)
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">Add your photos</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">
                Your profile is public to signed-in members. Your first photo becomes your profile picture. Add up to {{ app(\App\Services\SettingsService::class)->get('max_photos') }} photos and {{ app(\App\Services\SettingsService::class)->get('max_videos') }} videos.
            </p>

            {{-- Reading the selection and sending it to the app: lavender. --}}
            <div
                x-show="uploading"
                x-cloak
                class="mt-4 flex items-center gap-3 rounded-card bg-brand-soft px-4 py-3 text-brand-soft-ink"
                role="status"
                aria-live="polite"
            >
                <svg class="size-5 shrink-0 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                </svg>

                <div class="min-w-0 flex-1">
                    <p class="text-[13px] font-semibold">Getting your files ready&hellip;</p>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-pill bg-white/70" aria-hidden="true">
                        <div class="h-full rounded-pill bg-brand-soft-ink transition-[width] duration-200" x-bind:style="`width: ${progress}%`"></div>
                    </div>
                </div>

                <span class="text-[12px] font-bold tabular-nums" x-text="progress + '%'">0%</span>
            </div>

            {{-- Storing the files on R2: amber. --}}
            <div
                wire:loading.flex
                wire:target="uploadMedia"
                class="mt-4 items-center gap-3 rounded-card bg-coin-soft px-4 py-3 text-coin-ink"
                role="status"
                aria-live="polite"
            >
                <svg class="size-5 shrink-0 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                </svg>

                <div class="min-w-0 flex-1">
                    <p class="text-[13px] font-semibold">Saving to secure storage&hellip;</p>
                    <p class="text-[12px]">Keep this page open and we&rsquo;ll finish it for you.</p>
                </div>
            </div>

            <div class="mt-5 grid grid-cols-3 gap-2">
                @foreach ($this->photos as $photo)
                    <div class="relative aspect-square overflow-hidden rounded-tile bg-chip">
                        <img src="{{ $photo->url() }}" alt="" class="size-full object-cover" loading="lazy">

                        @if ($photo->is_profile_picture)
                            <span class="absolute left-1.5 top-1.5 rounded-pill bg-white/90 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-ink">Profile</span>
                        @else
                            <button
                                type="button"
                                class="absolute bottom-1.5 left-1.5 rounded-pill bg-white/90 px-2 py-1 text-[10px] font-bold text-ink"
                                wire:click="setProfilePicture({{ $photo->id }})"
                            >
                                Make profile
                            </button>
                        @endif

                        <button
                            type="button"
                            class="absolute right-1.5 top-1.5 grid size-7 place-items-center rounded-pill bg-white/90 text-ink"
                            wire:click="removeMedia({{ $photo->id }})"
                            aria-label="Remove photo"
                        >
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m7 7 10 10M17 7 7 17" />
                            </svg>
                        </button>
                    </div>
                @endforeach

                @foreach ($this->videos as $video)
                    <div class="relative col-span-2 row-span-2 overflow-hidden rounded-tile bg-chip">
                        <video src="{{ $video->url() }}" class="size-full object-cover" controls playsinline preload="metadata"></video>

                        <button
                            type="button"
                            class="absolute right-1.5 top-1.5 grid size-7 place-items-center rounded-pill bg-white/90 text-ink"
                            wire:click="removeMedia({{ $video->id }})"
                            aria-label="Remove video"
                        >
                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m7 7 10 10M17 7 7 17" />
                            </svg>
                        </button>
                    </div>
                @endforeach

                {{-- Selected files travelling to the app: lavender loading tiles. --}}
                <template x-if="uploading">
                    <template x-for="slot in pending" :key="`pending-${slot}`">
                        <div class="relative flex aspect-square flex-col items-center justify-center gap-1.5 rounded-tile bg-brand-soft text-brand-soft-ink">
                            <svg class="size-5 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                            </svg>
                            <span class="text-[11px] font-bold tabular-nums" x-text="progress + '%'">0%</span>
                        </div>
                    </template>
                </template>

                {{-- Files waiting for storage (lavender) and being stored on R2 (amber). --}}
                @foreach ($photoUploads as $pending)
                    <div
                        class="relative flex aspect-square flex-col items-center justify-center gap-1.5 rounded-tile bg-brand-soft text-brand-soft-ink transition-colors"
                        wire:loading.class="bg-coin-soft text-coin-ink"
                        wire:loading.class.remove="bg-brand-soft text-brand-soft-ink"
                        wire:target="uploadMedia"
                        aria-hidden="true"
                    >
                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" wire:loading.class="hidden" wire:target="uploadMedia">
                            <rect x="3.5" y="4.5" width="17" height="15" rx="3" />
                            <circle cx="9" cy="10" r="1.75" />
                            <path d="m4.5 17 4.5-4 3.5 3 3-2.5 4 3.5" />
                        </svg>
                        <svg class="hidden size-5 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" wire:loading.class.remove="hidden" wire:target="uploadMedia" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                        </svg>
                        <span class="text-[11px] font-bold" wire:loading.class="hidden" wire:target="uploadMedia">Ready</span>
                        <span class="hidden text-[11px] font-bold" wire:loading.class.remove="hidden" wire:target="uploadMedia">Saving</span>
                    </div>
                @endforeach

                @foreach ($videoUploads as $pending)
                    <div
                        class="relative col-span-2 row-span-2 flex flex-col items-center justify-center gap-2 rounded-tile bg-brand-soft text-brand-soft-ink transition-colors"
                        wire:loading.class="bg-coin-soft text-coin-ink"
                        wire:loading.class.remove="bg-brand-soft text-brand-soft-ink"
                        wire:target="uploadMedia"
                        aria-hidden="true"
                    >
                        <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" wire:loading.class="hidden" wire:target="uploadMedia">
                            <rect x="3.5" y="6" width="12" height="12" rx="2.5" />
                            <path d="m15.5 10 5-3v10l-5-3" />
                        </svg>
                        <svg class="hidden size-7 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" wire:loading.class.remove="hidden" wire:target="uploadMedia" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                        </svg>
                        <span class="text-[12px] font-bold" wire:loading.class="hidden" wire:target="uploadMedia">Ready to upload</span>
                        <span class="hidden text-[12px] font-bold" wire:loading.class.remove="hidden" wire:target="uploadMedia">Saving&hellip;</span>
                    </div>
                @endforeach
            </div>

            <div class="mt-5 grid grid-cols-2 gap-3">
                <div>
                    <label
                        for="photo-upload"
                        class="flex h-[48px] cursor-pointer items-center justify-center gap-2 rounded-pill border border-dashed border-line bg-surface text-[13px] font-semibold text-muted transition hover:border-accent"
                        x-bind:class="uploading ? 'pointer-events-none opacity-60' : ''"
                        wire:loading.class="pointer-events-none opacity-60"
                        wire:target="uploadMedia"
                    >
                        <svg x-show="uploading && active === 'photos'" x-cloak class="size-4 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                        </svg>
                        <svg x-show="!(uploading && active === 'photos')" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        <span x-text="uploading && active === 'photos' ? `Uploading ${progress}%` : 'Photos'">Photos</span>
                    </label>
                    <input id="photo-upload" type="file" wire:model="photoUploads" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="begin('photos', $event.target.files.length)">
                </div>

                <div>
                    <label
                        for="video-upload"
                        class="flex h-[48px] cursor-pointer items-center justify-center gap-2 rounded-pill border border-dashed border-line bg-surface text-[13px] font-semibold text-muted transition hover:border-accent"
                        x-bind:class="uploading ? 'pointer-events-none opacity-60' : ''"
                        wire:loading.class="pointer-events-none opacity-60"
                        wire:target="uploadMedia"
                    >
                        <svg x-show="uploading && active === 'videos'" x-cloak class="size-4 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5" class="opacity-25" />
                            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
                        </svg>
                        <svg x-show="!(uploading && active === 'videos')" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3.5" y="6" width="12" height="12" rx="2.5" />
                            <path d="m15.5 10 5-3v10l-5-3" />
                        </svg>
                        <span x-text="uploading && active === 'videos' ? `Uploading ${progress}%` : 'Video'">Video</span>
                    </label>
                    <input id="video-upload" type="file" wire:model="videoUploads" accept="video/mp4,video/quicktime,video/webm" class="sr-only" x-on:change="begin('videos', $event.target.files.length)">
                </div>
            </div>

            @if (count($photoUploads) > 0 || count($videoUploads) > 0)
                <x-ui.button type="button" variant="secondary" class="mt-3" wire:click="uploadMedia" wire:loading.attr="disabled" wire:target="uploadMedia">
                    <span wire:loading.remove wire:target="uploadMedia">Upload selected files</span>
                    <span wire:loading wire:target="uploadMedia">Saving to storage&hellip;</span>
                </x-ui.button>
            @endif

            @error('photoUploads') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            @error('videoUploads') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            @error('photoUploads.*') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            @error('videoUploads.*') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
        @elseif ($step === 2)
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">About you</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">A few details help people find something to say Hi about.</p>

            <div class="mt-6 space-y-4">
                <div x-data="{ count: {{ mb_strlen($bio) }} }">
                    <label for="bio" class="mb-1.5 block text-[13px] font-semibold text-ink">Bio</label>
                    <textarea
                        id="bio"
                        wire:model="bio"
                        rows="4"
                        maxlength="{{ config('profile.bio_max') }}"
                        x-on:input="count = $event.target.value.length"
                        class="field field-area"
                        placeholder="What should people know about you?"
                    ></textarea>
                    <p class="mt-1.5 text-right text-[12px] text-muted"><span x-text="count">0</span>/{{ config('profile.bio_max') }}</p>
                    @error('bio') <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="school" class="mb-1.5 block text-[13px] font-semibold text-ink">School</label>
                    <select id="school" wire:model="schoolId" class="field">
                        <option value="">Choose your school</option>
                        @foreach ($this->schools as $school)
                            <option value="{{ $school->id }}">{{ $school->name }}</option>
                        @endforeach
                    </select>
                    @error('schoolId') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <x-ui.field name="department" label="Department" wire:model="department" placeholder="e.g. Computer Science" required />

                <div>
                    <label for="level" class="mb-1.5 block text-[13px] font-semibold text-ink">Level</label>
                    <select id="level" wire:model="level" class="field">
                        <option value="">Choose your level</option>
                        @foreach (config('profile.levels') as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('level') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        @elseif ($step === 3)
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">The little things</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">Share as much as you like. You can edit these later.</p>

            <div class="mt-6 space-y-6">
                <div>
                    <p class="mb-2 text-[13px] font-semibold text-ink">What are you looking for?</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach (config('profile.relationship_goals') as $goal)
                            <button type="button" class="chip {{ $relationshipGoal === $goal ? 'chip-on' : '' }}" wire:click="$set('relationshipGoal', '{{ $goal }}')" aria-pressed="{{ $relationshipGoal === $goal ? 'true' : 'false' }}">
                                {{ $goal }}
                            </button>
                        @endforeach
                    </div>
                    @error('relationshipGoal') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <x-ui.field name="heightCm" label="Height (cm)" type="number" wire:model="heightCm" min="{{ config('profile.height_cm.min') }}" max="{{ config('profile.height_cm.max') }}" placeholder="170" />
                    <x-ui.field name="religion" label="Religion (optional)" wire:model="religion" placeholder="e.g. Christian" />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="smoking" class="mb-1.5 block text-[13px] font-semibold text-ink">Smoking</label>
                        <select id="smoking" wire:model="smoking" class="field">
                            <option value="">Prefer not to say</option>
                            @foreach (config('profile.smoking') as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="drinking" class="mb-1.5 block text-[13px] font-semibold text-ink">Drinking</label>
                        <select id="drinking" wire:model="drinking" class="field">
                            <option value="">Prefer not to say</option>
                            @foreach (config('profile.drinking') as $option)
                                <option value="{{ $option }}">{{ $option }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                @foreach ([
                    'interests' => ['label' => 'Interests', 'options' => config('profile.interests')],
                    'traits' => ['label' => 'Personality', 'options' => config('profile.traits')],
                    'languages' => ['label' => 'Languages', 'options' => config('profile.languages')],
                ] as $property => $group)
                    <div>
                        <p class="mb-2 text-[13px] font-semibold text-ink">{{ $group['label'] }}</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($group['options'] as $option)
                                <button type="button" class="chip {{ in_array($option, $this->{$property}, true) ? 'chip-on' : '' }}" wire:click="toggleOption('{{ $property }}', '{{ $option }}')" aria-pressed="{{ in_array($option, $this->{$property}, true) ? 'true' : 'false' }}">
                                    {{ $option }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                @error('heightCm') <p class="text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            </div>
        @elseif ($step === 4)
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">Who do you want to see?</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">We use this to fill your Discover grid. You can change it later.</p>

            <div class="mt-6 grid grid-cols-2 gap-3" role="radiogroup" aria-label="Interested in">
                @foreach (\App\Enums\Gender::cases() as $option)
                    <button
                        type="button"
                        wire:click="$set('interestedIn', '{{ $option->value }}')"
                        role="radio"
                        aria-checked="{{ $interestedIn === $option->value ? 'true' : 'false' }}"
                        @class([
                            'card flex h-24 flex-col items-center justify-center gap-1 text-[16px] font-semibold transition',
                            'ring-2 ring-accent' => $interestedIn === $option->value,
                            'text-muted' => $interestedIn !== $option->value,
                        ])
                    >
                        {{ $option->label() }}
                    </button>
                @endforeach
            </div>

            @error('interestedIn') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
        @elseif ($step === 5)
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">Where are you?</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">We use your location to show how far people are. Others only ever see rounded kilometres.</p>

            <div class="card mt-6 p-5">
                <h2 class="text-[16px] font-semibold text-ink">Use my location</h2>
                <p class="mt-1 text-[13px] leading-relaxed text-muted">Optional. It helps us sort Discover by distance.</p>

                <x-ui.button
                    type="button"
                    variant="secondary"
                    class="mt-4"
                    x-data
                    x-on:click="
                        navigator.geolocation.getCurrentPosition(
                            (position) => $wire.captureLocation(position.coords.latitude, position.coords.longitude),
                            () => $wire.markLocationDenied()
                        )
                    "
                >
                    Allow location
                </x-ui.button>

                @if ($locationDenied)
                    <p class="mt-2 text-[12px] font-medium text-muted">Location is off. Pick your city below and distance will be hidden.</p>
                @elseif ($lat !== null)
                    <p class="mt-2 text-[12px] font-medium text-success">Location added.</p>
                @endif
            </div>

            <div class="mt-5 space-y-4">
                <div>
                    <label for="state" class="mb-1.5 block text-[13px] font-semibold text-ink">State</label>
                    <select id="state" wire:model="state" class="field">
                        <option value="">Choose your state</option>
                        @foreach (config('profile.states') as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('state') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <x-ui.field name="city" label="City or campus" wire:model="city" placeholder="e.g. Yaba" required />
            </div>
        @endif
    </main>

    <div class="fixed inset-x-0 bottom-0 z-30 mx-auto w-full max-w-[480px] bg-gradient-to-t from-canvas via-canvas px-6 pb-safe pt-4">
        @error('finish')
            <p class="mb-2 text-center text-[13px] font-medium text-danger">{{ $message }}</p>
        @enderror

        @if ($step < 5)
            <x-ui.button type="button" wire:click="next" wire:loading.attr="disabled" wire:target="next,uploadMedia" x-bind:disabled="uploading">
                Continue
            </x-ui.button>
        @else
            <x-ui.button type="button" wire:click="finish" wire:loading.attr="disabled" wire:target="finish">
                <span wire:loading.remove wire:target="finish">Finish setup</span>
                <span wire:loading wire:target="finish">Saving&hellip;</span>
            </x-ui.button>
        @endif
    </div>
</div>
