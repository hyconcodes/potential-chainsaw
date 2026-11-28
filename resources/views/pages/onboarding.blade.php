<?php

use App\Enums\Gender;
use App\Enums\MediaType;
use App\Enums\ProfileVisibility;
use App\Models\Avatar;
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

    public string $visibility = '';

    public ?int $avatarId = null;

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

        $this->visibility = $profile->visibility?->value ?? '';
        $this->avatarId = $profile->avatar_id;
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
     * @return Collection<int, Avatar>
     */
    #[Computed]
    public function avatars(): Collection
    {
        $gender = auth()->user()->profile?->gender ?? Gender::Female;

        return Avatar::query()
            ->where('is_active', true)
            ->where('gender', $gender)
            ->orderBy('id')
            ->get();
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
            1 => $this->saveVisibility(),
            2 => $this->saveAvatar(),
            3 => $this->saveMediaStep(),
            4 => $this->saveAbout(),
            5 => $this->saveDetails(),
            6 => $this->savePreference(),
            default => null,
        };
    }

    public function back(): void
    {
        if ($this->step <= 1) {
            return;
        }

        $this->resetValidation();

        $this->step = $this->step === 3 && $this->visibility === ProfileVisibility::Public->value
            ? 1
            : $this->step - 1;
    }

    public function saveVisibility(): void
    {
        $this->validate([
            'visibility' => ['required', Rule::enum(ProfileVisibility::class)],
        ], [
            'visibility.required' => 'Choose how people see you.',
        ]);

        $this->profile()->update(['visibility' => $this->visibility]);

        $this->step = $this->visibility === ProfileVisibility::Private->value ? 2 : 3;
    }

    public function saveAvatar(): void
    {
        $avatar = Avatar::query()
            ->whereKey($this->avatarId)
            ->where('is_active', true)
            ->where('gender', $this->profile()->gender)
            ->first();

        if ($avatar === null) {
            $this->addError('avatarId', 'Choose an avatar to continue.');

            return;
        }

        $this->profile()->update(['avatar_id' => $avatar->getKey()]);

        $this->step = 3;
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
        if ($this->visibility === ProfileVisibility::Public->value
            && auth()->user()->media()->where('is_profile_picture', true)->doesntExist()) {
            $this->addError('photoUploads', 'Add at least one photo so people can recognise you.');

            return;
        }

        $this->step = 4;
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

        $this->step = 5;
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

        $this->step = 6;
    }

    public function savePreference(): void
    {
        $this->validate([
            'interestedIn' => ['required', Rule::enum(Gender::class)],
        ], [
            'interestedIn.required' => 'Choose who you want to see.',
        ]);

        $this->profile()->update(['interested_in' => $this->interestedIn]);

        $this->step = 7;
    }

    public function finish(): void
    {
        $profile = $this->profile();

        $details = $profile->details ?? [];

        $incomplete = $profile->visibility === null
            || ($profile->isPrivate() && $profile->avatar_id === null)
            || $profile->school_id === null
            || $profile->department === null
            || $profile->level === null
            || $profile->interested_in === null
            || blank($details['relationship_goal'] ?? null);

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
    $isPrivate = $visibility === \App\Enums\ProfileVisibility::Private->value;
    $progress = 7;
@endphp

<div class="flex min-h-dvh flex-col">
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
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">How should people see you?</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">You can change this later. Unlocks you receive keep working either way.</p>

            <div class="mt-6 space-y-3" role="radiogroup" aria-label="Profile visibility">
                @foreach ([
                    \App\Enums\ProfileVisibility::Public->value => [
                        'title' => 'Public',
                        'body' => 'Show your real photos. Anyone can say Hi for free.',
                        'icon' => 'sun',
                    ],
                    \App\Enums\ProfileVisibility::Private->value => [
                        'title' => 'Private',
                        'body' => 'Show an avatar. People unlock your photos with coins, and you earn from it.',
                        'icon' => 'lock',
                    ],
                ] as $value => $option)
                    <button
                        type="button"
                        wire:click="$set('visibility', '{{ $value }}')"
                        role="radio"
                        aria-checked="{{ $visibility === $value ? 'true' : 'false' }}"
                        @class([
                            'card flex w-full items-start gap-4 p-5 text-left transition',
                            'ring-2 ring-accent' => $visibility === $value,
                        ])
                    >
                        <span @class([
                            'grid size-12 shrink-0 place-items-center rounded-pill',
                            'bg-brand-soft text-brand-soft-ink' => $value === \App\Enums\ProfileVisibility::Private->value,
                            'bg-coin-soft text-coin-ink' => $value === \App\Enums\ProfileVisibility::Public->value,
                        ]) aria-hidden="true">
                            @if ($option['icon'] === 'lock')
                                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="5" y="10" width="14" height="10" rx="2.5" />
                                    <path d="M8.5 10V7.5a3.5 3.5 0 0 1 7 0V10" />
                                </svg>
                            @else
                                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="4" />
                                    <path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M18.7 5.3l-1.4 1.4M6.7 17.3l-1.4 1.4" />
                                </svg>
                            @endif
                        </span>

                        <span class="min-w-0 flex-1">
                            <span class="flex items-center justify-between gap-3">
                                <span class="text-[18px] font-semibold text-ink">{{ $option['title'] }}</span>

                                @if ($visibility === $value)
                                    <span class="grid size-6 place-items-center rounded-pill bg-accent text-accent-ink" aria-hidden="true">
                                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="m5 13 4 4L19 7" />
                                        </svg>
                                    </span>
                                @endif
                            </span>

                            <span class="mt-1 block text-[14px] leading-relaxed text-muted">{{ $option['body'] }}</span>
                        </span>
                    </button>
                @endforeach
            </div>

            @error('visibility') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror

            <div class="card mt-6 p-5">
                <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Campus rules</p>

                <ul class="mt-3 space-y-2 text-[14px] leading-relaxed text-ink">
                    <li class="flex gap-2">
                        <span class="text-accent" aria-hidden="true">&bull;</span>
                        <span>You must be 18 or older to use {{ config('app.name') }}.</span>
                    </li>
                    <li class="flex gap-2">
                        <span class="text-accent" aria-hidden="true">&bull;</span>
                        <span>No sexual content or solicitation. Reports of this lead to suspension.</span>
                    </li>
                    <li class="flex gap-2">
                        <span class="text-accent" aria-hidden="true">&bull;</span>
                        <span>No harassment, scams or fake accounts. Be decent to other students.</span>
                    </li>
                </ul>

                <p class="mt-3 text-[13px] leading-relaxed text-muted">
                    Use the Report button on any profile, post, comment or message. Reports are private and reviewed by the team.
                </p>
            </div>
        @elseif ($step === 2)
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">Pick your avatar</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">This is what people see until they unlock your real photos.</p>

            @if ($this->avatars->isEmpty())
                <div class="card mt-6 flex flex-col items-center px-6 py-12 text-center">
                    <div class="grid size-16 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                        <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="8" r="3.5" />
                            <path d="M5 20a7 7 0 0 1 14 0" />
                        </svg>
                    </div>
                    <h2 class="mt-4 text-[18px] font-semibold text-ink">No avatars yet</h2>
                    <p class="mt-2 text-[14px] leading-relaxed text-muted">An admin needs to upload avatars for your gender before you can finish.</p>
                </div>
            @else
                <div class="mt-6 grid grid-cols-3 gap-3" role="radiogroup" aria-label="Avatar">
                    @foreach ($this->avatars as $avatar)
                        <button
                            type="button"
                            wire:click="$set('avatarId', {{ $avatar->id }})"
                            role="radio"
                            aria-checked="{{ $avatarId === $avatar->id ? 'true' : 'false' }}"
                            @class(['relative aspect-square overflow-hidden rounded-tile bg-chip transition', 'ring-2 ring-accent ring-offset-2' => $avatarId === $avatar->id])
                        >
                            <img src="{{ $avatar->url() }}" alt="" class="size-full object-cover" loading="lazy">

                            @if ($avatarId === $avatar->id)
                                <span class="absolute right-2 top-2 grid size-6 place-items-center rounded-pill bg-accent text-accent-ink" aria-hidden="true">
                                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="m5 13 4 4L19 7" />
                                    </svg>
                                </span>
                            @endif
                        </button>
                    @endforeach
                </div>
            @endif

            @error('avatarId') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
        @elseif ($step === 3)
            <h1 class="text-[30px] font-bold leading-tight tracking-tight text-ink">Add your photos</h1>
            <p class="mt-2 text-[15px] leading-relaxed text-muted">
                @if ($isPrivate)
                    Hidden until someone unlocks you. Add up to {{ app(\App\Services\SettingsService::class)->get('max_photos') }} photos and {{ app(\App\Services\SettingsService::class)->get('max_videos') }} videos.
                @else
                    Your first photo becomes your profile picture. Add up to {{ app(\App\Services\SettingsService::class)->get('max_photos') }} photos and {{ app(\App\Services\SettingsService::class)->get('max_videos') }} videos.
                @endif
            </p>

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
            </div>

            <div class="mt-5 grid grid-cols-2 gap-3">
                <div>
                    <label for="photo-upload" class="flex h-[48px] cursor-pointer items-center justify-center gap-2 rounded-pill border border-dashed border-line bg-surface text-[13px] font-semibold text-muted transition hover:border-accent">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        Photos
                    </label>
                    <input id="photo-upload" type="file" wire:model="photoUploads" multiple accept="image/jpeg,image/png,image/webp" class="sr-only">
                </div>

                <div>
                    <label for="video-upload" class="flex h-[48px] cursor-pointer items-center justify-center gap-2 rounded-pill border border-dashed border-line bg-surface text-[13px] font-semibold text-muted transition hover:border-accent">
                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3.5" y="6" width="12" height="12" rx="2.5" />
                            <path d="m15.5 10 5-3v10l-5-3" />
                        </svg>
                        Video
                    </label>
                    <input id="video-upload" type="file" wire:model="videoUploads" accept="video/mp4,video/quicktime,video/webm" class="sr-only">
                </div>
            </div>

            @if (count($photoUploads) > 0 || count($videoUploads) > 0)
                <x-ui.button type="button" variant="secondary" class="mt-3" wire:click="uploadMedia" wire:loading.attr="disabled" wire:target="uploadMedia">
                    <span wire:loading.remove wire:target="uploadMedia">Upload selected files</span>
                    <span wire:loading wire:target="uploadMedia">Uploading&hellip;</span>
                </x-ui.button>
            @endif

            @error('photoUploads') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            @error('videoUploads') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            @error('photoUploads.*') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            @error('videoUploads.*') <p class="mt-3 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
        @elseif ($step === 4)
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
        @elseif ($step === 5)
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
        @elseif ($step === 6)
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
        @elseif ($step === 7)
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

        @if ($step < 7)
            <x-ui.button type="button" wire:click="next" wire:loading.attr="disabled" wire:target="next,uploadMedia">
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
