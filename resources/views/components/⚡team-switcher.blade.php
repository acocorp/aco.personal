<?php

use App\Data\UserTeam;
use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    public function currentTeam(): ?array
    {
        $team = Auth::user()->currentTeam;

        return $team ? [
            'id' => $team->id,
            'name' => $team->name,
            'slug' => $team->slug,
        ] : null;
    }

    /**
     * @return Collection<int, UserTeam>
     */
    public function teams(): Collection
    {
        return Auth::user()->toUserTeams(includeCurrent: true);
    }

    public function switchTeam(string $slug): void
    {
        $user = Auth::user();

        abort_unless(
            $user->belongsToTeam($team = Team::where('slug', $slug)->firstOrFail()),
            403
        );

        $currentTeamSlug = $user->currentTeam?->slug;

        $user->switchTeam($team);

        if (! request()->header('Referer')) {
            $this->redirectRoute('dashboard', ['current_team' => $team->slug], navigate: true);

            return;
        }

        if (! $currentTeamSlug) {
            $this->redirect(request()->header('Referer'), navigate: true);

            return;
        }

        $redirectTo = $this->replaceCurrentTeamInReferer(
            request()->header('Referer'),
            $currentTeamSlug,
            $team->slug,
        );

        $this->redirect($redirectTo ?? request()->header('Referer'), navigate: true);
    }

    protected function replaceCurrentTeamInReferer(string $referer, string $currentTeamSlug, string $newTeamSlug): ?string
    {
        $redirectTo = preg_replace(
            '#/'.preg_quote($currentTeamSlug, '#').'(?=/|\?|$)#',
            '/'.$newTeamSlug,
            $referer,
            1,
        );

        return preg_replace(
            '#([?&]current_team=)'.preg_quote($currentTeamSlug, '#').'(?=&|$)#',
            '$1'.$newTeamSlug,
            $redirectTo ?? $referer,
            1,
        );
    }
}; ?>

<div>
    <flux:dropdown position="bottom" align="start">
        <button
            type="button"
            class="group flex h-9 w-full items-center gap-2 rounded-md border border-line bg-surface px-2 text-start transition-colors duration-150 ease-fluid hover:border-line-strong focus-ring md:max-lg:justify-center md:max-lg:border-0 md:max-lg:bg-transparent md:max-lg:px-0"
            aria-label="{{ __('Switch team') }}"
            data-test="team-switcher-trigger"
        >
            <span class="grid size-5 shrink-0 place-items-center rounded bg-selected text-2xs font-semibold text-ink uppercase">{{ Str::substr($this->currentTeam()['name'] ?? '?', 0, 1) }}</span>
            <span class="min-w-0 flex-1 truncate text-[13px] font-medium text-ink md:max-lg:sr-only">{{ $this->currentTeam()['name'] ?? __('Select team') }}</span>
            <flux:icon.chevron-up-down variant="micro" class="size-4 shrink-0 text-ink-subtle md:max-lg:hidden" />
        </button>

        <flux:menu class="min-w-60">
            <flux:menu.heading>{{ __('Teams') }}</flux:menu.heading>

            @foreach ($this->teams() as $team)
                <flux:menu.item wire:click="switchTeam('{{ $team->slug }}')" class="cursor-pointer" data-test="team-switcher-item">
                    <div class="flex w-full items-center justify-between gap-3">
                        <span class="truncate">{{ $team->name }}</span>
                        @if ($team->isCurrent)
                            <flux:icon.check variant="micro" class="size-4 shrink-0" />
                        @endif
                    </div>
                </flux:menu.item>
            @endforeach

            <flux:menu.separator />

            <flux:modal.trigger name="create-team-switcher">
                <flux:menu.item icon="plus" class="cursor-pointer" data-test="team-switcher-new-team">
                    {{ __('New team') }}
                </flux:menu.item>
            </flux:modal.trigger>
        </flux:menu>
    </flux:dropdown>
</div>
