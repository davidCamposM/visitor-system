{{--
    Lista desplegable accesible, con las mismas reglas que x-form.input. Las opciones van
    dentro del componente; cada vista decide cuál va marcada.

    Uso:
    <x-form.select name="responsible_id" label="Responsable">
        <option value="7">Ana Pérez</option>
    </x-form.select>
--}}
@props([
    'name',
    'label',
    'hint' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hintId = $id.'-hint';
    $errorId = $id.'-error';
    $hasError = $errors->has($name);
    $describedBy = collect([$hint ? $hintId : null, $hasError ? $errorId : null])->filter()->implode(' ');
@endphp

<div>
    <label for="{{ $id }}" class="block font-bold text-ink">{{ $label }}</label>

    @if ($hint)
        <p id="{{ $hintId }}" class="mt-0.5 text-sm text-muted">{{ $hint }}</p>
    @endif

    <select
        id="{{ $id }}"
        name="{{ $name }}"
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        {{ $attributes->except('id')->class([
            'mt-1.5 block w-full rounded-md border bg-white px-3 py-2 text-base text-ink',
            'focus:outline-2 focus:outline-offset-1',
            'border-danger focus:outline-danger' => $hasError,
            'border-field focus:outline-navy' => ! $hasError,
        ]) }}
    >
        {{ $slot }}
    </select>

    @if ($hasError)
        <p id="{{ $errorId }}" class="mt-1.5 text-sm font-bold text-danger">{{ $errors->first($name) }}</p>
    @endif
</div>
