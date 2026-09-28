{{-- Shown on sign in and sign up when the visitor came from a team invitation. --}}
@props([
    'invitation',
    'action',
])

<x-kronofit.alert tone="info" data-test="team-invitation-alert">
    {{ __(':action to join the ":team" team.', ['action' => $action, 'team' => $invitation['teamName']]) }}
</x-kronofit.alert>
