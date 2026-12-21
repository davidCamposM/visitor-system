{{-- Mantenimiento (503): el sistema se está actualizando. Sin enlace: la página principal tampoco abriría. --}}
<x-error-page code="503" title="El sistema está en mantenimiento" :home="false">
    <p>Lo estamos actualizando. Vuelve a intentarlo en unos minutos.</p>
</x-error-page>
