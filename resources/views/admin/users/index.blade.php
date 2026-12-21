{{-- Administración de cuentas (RF-02): todas las cuentas con su rol y su estado. --}}
<x-layouts.app title="Cuentas">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 class="text-3xl font-bold text-ink">Cuentas de usuario</h1>

        @can('create', App\Models\User::class)
            <a
                href="{{ route('admin.users.create') }}"
                class="inline-flex items-center justify-center rounded-md bg-navy px-4 py-2 font-bold text-white hover:bg-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
            >
                Crear cuenta
            </a>
        @endcan
    </div>

    <x-status class="mt-6" />

    <p class="mt-3 max-w-prose text-lg text-muted">
        {{ $users->count() }} {{ $users->count() === 1 ? 'cuenta' : 'cuentas' }} en el sistema.
        Las desactivadas no pueden iniciar sesión.
    </p>

    {{-- relative: el texto oculto de "Editar" se queda en el marco. La primera columna puede cortar
         una palabra larga (un correo) para que las demás quepan. --}}
    <div class="relative mt-8 overflow-x-auto rounded-lg border border-line bg-white">
        <table class="w-full text-left">
            <caption class="sr-only">Cuentas de usuario, ordenadas por nombre</caption>

            <thead class="border-b border-line bg-paper text-sm text-muted">
                <tr>
                    <th scope="col" class="px-4 py-3 font-bold">Nombre y correo</th>
                    {{-- En el teléfono el rol y el estado van bajo el nombre, para que "Editar" quepa. --}}
                    <th scope="col" class="hidden px-4 py-3 font-bold sm:table-cell">Rol</th>
                    <th scope="col" class="hidden px-4 py-3 font-bold sm:table-cell">Estado</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">Acciones</span></th>
                </tr>
            </thead>

            <tbody class="divide-y divide-line">
                @foreach ($users as $user)
                    <tr @class(['text-muted' => ! $user->is_active])>
                        <th scope="row" class="px-4 py-3 align-top font-normal wrap-anywhere">
                            <span class="block font-bold {{ $user->is_active ? 'text-ink' : '' }}">
                                {{ $user->name }}
                                @if ($user->is(auth()->user()))
                                    <span class="font-normal text-muted">(tú)</span>
                                @endif
                            </span>
                            <span class="block text-sm text-muted">{{ $user->email }}</span>
                            <span class="mt-1 block text-sm sm:hidden">{{ $user->role->label() }}</span>
                            <span class="mt-1 block sm:hidden"><x-account-status :active="$user->is_active" /></span>
                        </th>

                        <td class="hidden px-4 py-3 align-top sm:table-cell">{{ $user->role->label() }}</td>

                        <td class="hidden px-4 py-3 align-top whitespace-nowrap sm:table-cell">
                            <x-account-status :active="$user->is_active" />
                        </td>

                        <td class="px-4 py-3 text-right align-top">
                            @can('update', $user)
                                {{-- El texto oculto dice de quién es la cuenta a los lectores de pantalla. --}}
                                <a
                                    href="{{ route('admin.users.edit', $user) }}"
                                    class="font-bold text-navy underline underline-offset-4 hover:text-navy-dark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy"
                                >Editar <span class="sr-only">la cuenta de {{ $user->name }}</span></a>
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.app>
