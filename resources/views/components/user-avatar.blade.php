@props(['user', 'size' => 'medium'])

<span {{ $attributes->class(['user-avatar', 'user-avatar-'.$size]) }} aria-hidden="true">
    @if ($user->profile_photo_path)
        <img src="{{ $user->profilePhotoUrl() }}" alt="">
    @else
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="8" r="4" />
            <path d="M4 21a8 8 0 0 1 16 0" />
        </svg>
    @endif
</span>
