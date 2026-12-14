@php
    $withStatus = $withStatus ?? false;
@endphp

<x-aco.form-section :title="__('Who they are')" :description="__('How to find and reach the student.')">
    @include('pages.students.fields.who')
</x-aco.form-section>

<x-aco.form-section :title="__('Initial context')" :description="__('What you already know. The rest comes as you train them.')">
    @include('pages.students.fields.context')
</x-aco.form-section>

@if ($this->choosesResponsible || $withStatus)
    <x-aco.form-section :title="__('Follow-up')" :description="$withStatus ? __('Who is responsible for them, and whether they are active.') : __('Who is responsible for them.')">
        @include('pages.students.fields.follow-up', ['withStatus' => $withStatus])
    </x-aco.form-section>
@endif
