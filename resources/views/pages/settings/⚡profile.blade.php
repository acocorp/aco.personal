<?php

use App\Actions\Users\Avatar;
use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules, WithFileUploads;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public bool $whatsapp = false;
    public string $cref = '';

    public ?TemporaryUploadedFile $photo = null;

    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
        $this->phone = (string) Auth::user()->phone;
        $this->whatsapp = Auth::user()->whatsapp;
        $this->cref = (string) Auth::user()->cref;
    }

    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([...$this->profileRules($user->id), ...$this->contactRules()]);

        $user->fill([
            ...$validated,
            'phone' => $validated['phone'] ?: null,
            'cref' => $validated['cref'] ? strtoupper($validated['cref']) : null,
        ]);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->cref = (string) $user->cref;

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    public function updatedPhoto(Avatar $avatar): void
    {
        $this->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=512,max_height=512']]);

        $avatar->store(Auth::user(), (string) $this->photo?->get(), (string) $this->photo?->extension());

        $this->reset('photo');

        Flux::toast(variant: 'success', text: __('Photo updated.'));

        $this->redirectRoute('profile.edit', navigate: true);
    }

    public function removePhoto(Avatar $avatar): void
    {
        $avatar->remove(Auth::user());

        Flux::toast(variant: 'success', text: __('Photo removed.'));

        $this->redirectRoute('profile.edit', navigate: true);
    }

    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your photo, name and email address')">
    <x-aco.panel :title="__('Your details')">
        <x-aco.avatar-input
            class="mb-6"
            model="photo"
            remove="removePhoto"
            :name="auth()->user()->name"
            :initials="auth()->user()->initials()"
            :src="auth()->user()->avatarUrl()"
        />

        <form wire:submit="updateProfileInformation" id="profile-form" class="space-y-5">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div class="space-y-3">
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <x-aco.alert tone="warning" :title="__('Your email address is unverified.')">
                        <flux:link class="cursor-pointer text-sm" wire:click.prevent="resendVerificationNotification">
                            {{ __('Click here to re-send the verification email.') }}
                        </flux:link>
                        @if (session('status') === 'verification-link-sent')
                            <p class="mt-1 font-medium text-success">{{ __('A new verification link has been sent to your email address.') }}</p>
                        @endif
                    </x-aco.alert>
                @endif
            </div>

            <div class="grid items-start gap-5 sm:grid-cols-2">
                <div class="space-y-2.5">
                    <x-aco.phone-input wire:model="phone" :label="__('Phone')" autocomplete="tel" data-test="profile-phone" />
                    <flux:checkbox wire:model="whatsapp" :label="__('It is WhatsApp')" data-test="profile-whatsapp" />
                </div>

                <flux:input wire:model="cref" :label="__('CREF')" placeholder="012345-G/SP" mask="999999-a/aa" data-test="profile-cref" />
            </div>
        </form>

        <x-slot:footer>
            <x-aco.loading target="updateProfileInformation">{{ __('Saving…') }}</x-aco.loading>
            <flux:button variant="primary" size="sm" type="submit" form="profile-form" class="ms-auto" data-test="update-profile-button">{{ __('Save') }}</flux:button>
        </x-slot:footer>
    </x-aco.panel>

    @if ($this->showDeleteUser)
        <livewire:pages::settings.delete-user-form />
    @endif
</x-pages::settings.layout>
