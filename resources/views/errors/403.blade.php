{{--
    Sin permiso (403). Si la Policy dio un motivo propio ("No puedes desactivar tu propia cuenta."),
    se muestra. Sin motivo, Laravel deja un texto en inglés que no se muestra.
--}}
@php
    $reason = $exception->getMessage();
    $reason = in_array($reason, ['', 'This action is unauthorized.'], true) ? null : $reason;
@endphp

<x-error-page code="403" title="No tienes permiso para ver esta página">
    @if ($reason)
        <p class="font-bold text-ink">{{ $reason }}</p>
    @endif
    <p>Tu cuenta no tiene acceso a esta página. Si crees que deberías tenerlo, habla con la administración del sistema.</p>
</x-error-page>
