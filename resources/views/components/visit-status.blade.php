{{--
    Estado de una visita (RF-07): Próxima, En curso o Finalizada. Se dice con palabras; el punto
    solo acompaña: vacío si aún no empieza, verde si está en curso y gris si ya terminó.

    Uso: <x-visit-status :status="$visit->status" />
--}}
@use('App\Enums\VisitStatus')

@props(['status'])

@php
    [$color, $dot] = match ($status) {
        VisitStatus::Upcoming => ['text-navy', 'border border-navy'],
        VisitStatus::InProgress => ['text-leaf', 'bg-leaf'],
        VisitStatus::Finished => ['text-muted', 'bg-muted'],
    };
@endphp

<span {{ $attributes->class(['inline-flex items-center gap-1.5 text-sm font-bold', $color]) }}>
    <span class="size-2 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
    {{ $status->label() }}
</span>
