{{--
    Página vencida (419): se envió un formulario con la marca de seguridad vencida. Con los
    navegadores actuales casi no ocurre (Laravel 13 reconoce el envío desde el mismo sitio); si la
    sesión venció, la persona llega a la entrada con el motivo (bootstrap/app.php).
--}}
<x-error-page code="419" title="La página venció">
    <p>Pasó mucho tiempo desde que abriste la página y, por seguridad, lo que enviaste no se guardó.</p>
    <p>Vuelve a abrir la página y envíalo de nuevo.</p>
</x-error-page>
