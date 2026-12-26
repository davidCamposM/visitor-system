{{--
    Campo de formulario accesible: la etiqueta apunta al campo y, si hay un error
    de validación, el mensaje aparece debajo del campo y se anuncia a los lectores
    de pantalla (aria-invalid y aria-describedby).

    Uso: <x-form.input name="email" label="Correo electrónico" type="email" required />
    Con described-by="id" se anuncia además una nota que está fuera del campo. Con :errors se usan esos
    errores en vez de los de la página.
--}}
@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'describedBy' => null,
    'errors',
])

@php
    $id = $attributes->get('id', $name);
    $hintId = $id.'-hint';
    $errorId = $id.'-error';
    $hasError = $errors->has($name);
    // Una lista (solo posible si se altera el envío) no se puede mostrar: el campo queda vacío, con su error.
    $written = is_array(old($name)) ? '' : old($name, $value);
    $ariaDescribedBy = collect([$hint ? $hintId : null, $describedBy, $hasError ? $errorId : null])->filter()->implode(' ');
@endphp

<div>
    <label for="{{ $id }}" class="block font-bold text-ink">{{ $label }}</label>

    @if ($hint)
        <p id="{{ $hintId }}" class="mt-0.5 text-sm text-muted">{{ $hint }}</p>
    @endif

    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if ($type !== 'password') value="{{ $written }}" @endif
        @if ($ariaDescribedBy !== '') aria-describedby="{{ $ariaDescribedBy }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        {{ $attributes->except('id')->class([
            'mt-1.5 block w-full rounded-md border bg-white px-3 py-2 text-base text-ink',
            'focus:outline-2 focus:outline-offset-1',
            'border-danger focus:outline-danger' => $hasError,
            'border-field focus:outline-navy' => ! $hasError,
        ]) }}
    >

    @if ($hasError)
        <p id="{{ $errorId }}" class="mt-1.5 text-sm font-bold text-danger">{{ $errors->first($name) }}</p>
    @endif
</div>
