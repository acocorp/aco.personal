{{--
    The badge of a status enum (ProgramStatus, StudentStatus, AppointmentStatus,
    SessionStatus, RestrictionSeverity): its label in its tone. icon adds the
    shape of kronofit.status-icon, for statuses that also have one.
--}}
@props(['value', 'icon' => false])

<x-kronofit.badge :tone="$value->tone()" {{ $attributes }}>
    @if ($icon)
        <x-kronofit.status-icon :status="$value" class="-ms-0.5 size-2.5" />
    @endif
    {{ $value->label() }}
</x-kronofit.badge>
