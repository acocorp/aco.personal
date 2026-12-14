<?php

use App\Actions\Teams\Accept;
use App\Models\TeamInvitation;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public bool $showPendingInvitationsModal = true;

    public function mount(): void
    {
        if (session()->pull('team-invitation-accepted')) {
            Flux::toast(variant: 'success', text: __('Invitation accepted.'));
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, array{code: string, inviter_name: string, team_name: string}>
     */
    #[Computed]
    public function pendingInvitations(): \Illuminate\Support\Collection
    {
        return TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->pendingFor(Auth::user())
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviter_name' => $invitation->inviter->name,
                'team_name' => $invitation->team->name,
            ]);
    }

    public function acceptInvitation(string $code, Accept $accept): void
    {
        $accept->handle(Auth::user(), $code);

        session()->flash('team-invitation-accepted', true);

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function declineInvitation(string $code, Accept $accept): void
    {
        $accept->find(Auth::user(), $code)->delete();

        Flux::toast(variant: 'success', text: __('Invitation declined.'));
    }
}; ?>

<div>
    @if ($this->pendingInvitations->isNotEmpty())
        <x-aco.dialog name="pending-invitations" wire:model="showPendingInvitationsModal" :title="__('Pending team invitations')" :description="__('Accept or decline the teams you have been invited to join.')" focusable>
            <x-aco.rows data-test="pending-invitations-modal">
                @foreach ($this->pendingInvitations as $invitation)
                    <x-aco.row wire:key="pending-{{ $invitation['code'] }}" data-test="pending-invitation-row">
                        {{ $invitation['team_name'] }}
                        <x-slot:meta>{{ __(':inviter invited you to join this team.', ['inviter' => $invitation['inviter_name']]) }}</x-slot:meta>
                        <x-slot:trailing>
                            <flux:button size="sm" variant="ghost" wire:click="declineInvitation('{{ $invitation['code'] }}')" wire:loading.attr="disabled" data-test="pending-invitation-decline">{{ __('Decline') }}</flux:button>
                            <flux:button size="sm" variant="primary" wire:click="acceptInvitation('{{ $invitation['code'] }}')" wire:loading.attr="disabled" data-test="pending-invitation-accept">{{ __('Accept') }}</flux:button>
                        </x-slot:trailing>
                    </x-aco.row>
                @endforeach
            </x-aco.rows>
        </x-aco.dialog>
    @endif
</div>
