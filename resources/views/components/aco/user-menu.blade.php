@php($user = auth()->user())

<flux:dropdown position="bottom" align="end" :attributes="$attributes">
    <button
        type="button"
        class="flex items-center gap-1.5 rounded-full border border-line p-1 transition-colors duration-150 ease-fluid hover:border-line-strong hover:bg-hover focus-ring"
        aria-label="{{ __('Account') }}"
        data-test="sidebar-menu-button"
    >
        <flux:avatar :name="$user->name" :initials="$user->initials()" :src="$user->avatarUrl()" size="sm" circle class="shrink-0" />
        <flux:icon.chevron-down variant="micro" class="me-1 size-4 shrink-0 text-ink-subtle" />
    </button>

    <flux:menu class="min-w-64">
        <div class="px-2 py-1.5">
            <div class="truncate text-sm font-semibold text-ink">{{ $user->name }}</div>
            <div class="truncate text-xs text-ink-subtle">{{ $user->email }}</div>
        </div>
        <flux:menu.separator />
        <flux:menu.item :href="route('profile.edit')" icon="user-circle" wire:navigate data-test="nav-settings">{{ __('Profile') }}</flux:menu.item>
        <flux:menu.item :href="route('security.edit')" icon="shield-check" wire:navigate>{{ __('Security') }}</flux:menu.item>
        <flux:menu.item :href="route('teams.show')" icon="user-group" wire:navigate data-test="nav-team">{{ __('Team') }}</flux:menu.item>
        <flux:menu.separator />
        <form method="POST" action="{{ route('logout') }}" class="w-full">
            @csrf
            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                {{ __('Log out') }}
            </flux:menu.item>
        </form>
    </flux:menu>
</flux:dropdown>
