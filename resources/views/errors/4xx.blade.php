{{--
    Cualquier otro error de la solicitud (4xx) sin página propia: por ejemplo, abrir con un enlace
    una dirección que solo recibe formularios, como "Cerrar sesión" (405).
--}}
<x-error-page :code="$exception->getStatusCode()" title="No se pudo completar lo que pediste">
    <p>La dirección no sirve para esta acción. Vuelve a la página principal y sigue desde ahí.</p>
</x-error-page>
