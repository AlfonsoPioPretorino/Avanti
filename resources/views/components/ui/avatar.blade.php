{{--
    Round avatar: the picture when there is one, else initials. Pass a `user` (profile picture + initials of
    first/last name), a `member` (staff photo, falling back to the linked user's picture; first letter of the
    display name) or `src` + `name`. `size`: xs (24) | sm (32) | md (40, default) | lg (80) | xl (96).
    `tone` of the initials: ink (default) | soft | brand.
    `decorative` (default false): the name is already written next to it, so the image gets alt="" and the
    initials are hidden from screen readers.
--}}
@props([
    'user' => null,
    'member' => null,
    'src' => null,
    'name' => null,
    'initials' => null,
    'size' => 'md',
    'tone' => 'ink',
    'decorative' => false,
])

@php
    if ($user instanceof \App\Models\User) {
        $src ??= $user->avatarUrl();
        $name ??= $user->full_name;
        $initials ??= $user->initials();
    } elseif ($member instanceof \App\Models\ShopMember) {
        $src ??= $member->photoUrl();
        $name ??= $member->display_name;
    }

    $name = (string) $name;
    $initials ??= mb_strtoupper(mb_substr(trim($name), 0, 1));
    [$box, $text] = match ($size) {
        'xs' => ['size-6', 'text-[10px]'],
        'sm' => ['size-8', 'text-xs'],
        'lg' => ['size-20', 'text-2xl'],
        'xl' => ['size-24', 'text-3xl'],
        default => ['size-10', 'text-sm'],
    };
    $palette = match ($tone) {
        'soft' => 'bg-stone-100 text-stone-600',
        'brand' => 'bg-brand-50 text-brand-700',
        default => 'bg-ink text-white',
    };
    $pixels = ['xs' => 24, 'sm' => 32, 'lg' => 80, 'xl' => 96][$size] ?? 40;
@endphp

@if ($src)
    <img src="{{ $src }}" alt="{{ $decorative ? '' : __('ui.avatar.alt', ['name' => $name]) }}" width="{{ $pixels }}" height="{{ $pixels }}" loading="lazy"
         {{ $attributes->class([$box, 'shrink-0 rounded-full object-cover ring-1 ring-stone-200']) }}>
@else
    <span @if ($decorative) aria-hidden="true" @else role="img" aria-label="{{ __('ui.avatar.alt', ['name' => $name]) }}" @endif
          {{ $attributes->class([$box, $text, $palette, 'inline-flex shrink-0 items-center justify-center rounded-full font-semibold select-none']) }}>{{ $initials }}</span>
@endif
