{{--
    The account at the foot of the sidebar: who is signed in, settings and sign out.
    compact: the avatar only (the tablet rail and the phone top bar).
--}}
@props([
    'compact' => false,
    'position' => 'top',
])

@php($user = auth()->user())

<flux:dropdown :position="$position" align="start" :attributes="$attributes">
    <button
        type="button"
        @class([
            'group flex items-center gap-2.5 rounded-md text-start transition-colors duration-150 ease-fluid hover:bg-hover focus-ring',
            'w-full p-1.5' => ! $compact,
            'p-1' => $compact,
        ])
        aria-label="{{ __('Account') }}"
        data-test="sidebar-menu-button"
    >
        <flux:avatar :name="$user->name" :initials="$user->initials()" size="xs" class="shrink-0" />
        @unless ($compact)
            <span class="grid min-w-0 flex-1 leading-tight">
                <span class="truncate text-[13px] font-medium text-ink">{{ $user->name }}</span>
                <span class="truncate text-xs text-ink-subtle">{{ $user->email }}</span>
            </span>
            <flux:icon.chevron-up-down variant="micro" class="size-4 shrink-0 text-ink-subtle" />
        @endunless
    </button>

    <flux:menu class="min-w-60">
        <div class="px-2 py-1.5">
            <div class="truncate text-sm font-medium text-ink">{{ $user->name }}</div>
            <div class="truncate text-xs text-ink-subtle">{{ $user->email }}</div>
        </div>
        <flux:menu.separator />
        <flux:menu.item :href="route('profile.edit')" icon="user-circle" wire:navigate>{{ __('Profile') }}</flux:menu.item>
        <flux:menu.item :href="route('security.edit')" icon="shield-check" wire:navigate>{{ __('Security') }}</flux:menu.item>
        <flux:menu.item :href="route('appearance.edit')" icon="swatch" wire:navigate>{{ __('Appearance') }}</flux:menu.item>
        <flux:menu.separator />
        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                {{ __('Log out') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
