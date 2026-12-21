{{--
    Estado de una cuenta, Activa o Desactivada. Se dice con palabras; el color solo acompaña.

    Uso: <x-account-status :active="$user->is_active" />
--}}
@props(['active'])

@if ($active)
    <span class="inline-flex items-center gap-1.5 text-sm font-bold text-leaf">
        <span class="size-2 rounded-full bg-leaf" aria-hidden="true"></span>
        Activa
    </span>
@else
    <span class="inline-flex items-center gap-1.5 text-sm font-bold text-muted">
        <span class="size-2 rounded-full border border-muted" aria-hidden="true"></span>
        Desactivada
    </span>
@endif
