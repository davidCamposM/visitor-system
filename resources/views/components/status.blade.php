{{--
    Aviso de confirmación tras una acción ("Cuenta creada…", "Cerraste tu sesión.").
    Muestra el mensaje que el controlador dejó en session('status'); si no hay, no muestra nada.
    role="status" hace que los lectores de pantalla lo anuncien.

    Uso: <x-status class="mt-6" />
--}}
@if (session('status'))
    <p role="status" {{ $attributes->class(['border-l-4 border-leaf bg-white px-4 py-3 text-ink']) }}>
        {{ session('status') }}
    </p>
@endif
