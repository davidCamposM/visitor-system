-- Base de datos separada para las pruebas automáticas (php artisan test).
-- Así las pruebas nunca borran los datos de desarrollo.
CREATE DATABASE IF NOT EXISTS visitas_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON visitas_test.* TO 'visitas'@'%';
FLUSH PRIVILEGES;
