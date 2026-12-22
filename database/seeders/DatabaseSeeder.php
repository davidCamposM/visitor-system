<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * No carga nada: los tipos de visita llegan con las migraciones, y el administrador se crea con `php
 * artisan users:create-admin`, para que ninguna contraseña quede escrita en el código.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void {}
}
