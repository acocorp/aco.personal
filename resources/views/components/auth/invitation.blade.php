@props([
    'invitation',
    'action',
])

<x-aco.alert tone="info" data-test="team-invitation-alert">
    {{ __(':action to join the ":team" team.', ['action' => $action, 'team' => $invitation['teamName']]) }}
</x-aco.alert>
