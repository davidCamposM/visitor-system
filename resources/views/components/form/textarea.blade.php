{{--
    Área de texto accesible, con las mismas reglas que x-form.input: la etiqueta apunta al
    campo y la ayuda y el error se anuncian a los lectores de pantalla.

    Uso: <x-form.textarea name="purpose" label="Objetivo de la visita" rows="4" required />
--}}
@props([
    'name',
    'label',
    'value' => null,
    'hint' => null,
])

@php
    $id = $attributes->get('id', $name);
    $hintId = $id.'-hint';
    $errorId = $id.'-error';
    $hasError = $errors->has($name);
    // Una lista (solo posible si se altera el envío) no se puede mostrar: el campo queda vacío, con su error.
    $written = is_array(old($name)) ? '' : old($name, $value);
    $describedBy = collect([$hint ? $hintId : null, $hasError ? $errorId : null])->filter()->implode(' ');
@endphp

<div>
    <label for="{{ $id }}" class="block font-bold text-ink">{{ $label }}</label>

    @if ($hint)
        <p id="{{ $hintId }}" class="mt-0.5 text-sm text-muted">{{ $hint }}</p>
    @endif

    <textarea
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
    >{{ $written }}</textarea>

    @if ($hasError)
        <p id="{{ $errorId }}" class="mt-1.5 text-sm font-bold text-danger">{{ $errors->first($name) }}</p>
    @endif
</div>
