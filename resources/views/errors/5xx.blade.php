{{-- Cualquier otra falla del servidor (5xx) sin página propia. --}}
<x-error-page :code="$exception->getStatusCode()" title="Algo falló en el sistema">
    <p>No es por algo que hayas hecho. La falla quedó registrada para revisarla.</p>
    <p>Vuelve a intentarlo en unos minutos. Si se repite, avisa a la administración del sistema.</p>
</x-error-page>
