# Asistencia por materia

Aplicación multiusuario en PHP y SQLite para registrar asistencia por DNI y consultar informes por curso y materia. La interfaz y la API usan UTF-8.

## Iniciar en Windows

Se necesita PHP 8.2 o superior con PDO y `pdo_sqlite`. Desde la raíz del proyecto, usá PHP del sistema:

```powershell
$php = 'php'
$phpFlags = @()
```

Si en esta carpeta tenés PHP portátil, podés configurarlo así:

```powershell
$php = (Resolve-Path '.php-runtime/php.exe').Path
$extensionDir = (Resolve-Path '.php-runtime/ext').Path
$phpFlags = @('-d', "extension_dir=$extensionDir", '-d', 'extension=pdo_sqlite')
```

En la misma terminal, creá la primera cuenta de administración. Elegí una contraseña de 12 a 72 bytes.

```powershell
$OutputEncoding = [System.Text.UTF8Encoding]::new($false)
$clave = Read-Host 'Contraseña del administrador' -AsSecureString
([System.Net.NetworkCredential]::new('', $clave)).Password | & $php @phpFlags backend/create-admin.php admin 'Administración'
Remove-Variable clave
& $php @phpFlags -S 127.0.0.1:8000 -t frontend/public
```

Abrí [la aplicación local](http://127.0.0.1:8000/) e iniciá sesión con el usuario `admin` y la contraseña que ingresaste. Creá la cuenta una vez por base de datos. El servidor integrado se usa para desarrollo local.

## Usar la aplicación

1. Desde **Administración**, creá un curso con su ciclo lectivo, una materia y una cuenta docente.
2. Inscribí al alumno con su DNI de 7 u 8 dígitos, sin puntos. Un DNI puede inscribirse en otro curso reutilizando el mismo nombre.
3. Asigná la materia y el docente al curso. Configurá el límite de faltas y cargá los horarios. Se permite un bloque por día para cada asignación. Se rechazan cruces del docente o del curso dentro del mismo ciclo.
4. Entrá como docente y registrá **presente**, **tardanza** o **ausente** para un DNI en un curso y materia asignados. Hay un registro por alumno, asignación y fecha. La fecha debe pertenecer al ciclo lectivo. Marcá **Corregir un registro existente** para modificar su estado.
5. Abrí **Panel de informes** y elegí **Total** o **Por alumno**. El rango de fechas filtra los registros y sus totales. El límite se calcula para todo el ciclo lectivo usando las ausencias registradas. Las tardanzas tienen su propio contador. La asistencia puede cargarse en días de clase excepcionales aunque difieran del horario semanal.

Administración puede gestionar el catálogo y consultar todas las asignaciones. Cada docente solo puede registrar y consultar las asignaciones propias.

## Datos existentes

La base se guarda en `backend/data/attendance.sqlite`. La migración se aplica en la primera operación que abre la base, incluida la creación de administración. Si tenés registros previos, cerrá el servidor y guardá una copia de la base antes de actualizar. Los alumnos y las materias se reutilizan y las asistencias anteriores quedan visibles en **Historial anterior**, con sus inscripciones por materia originales. Para comenzar a tomar asistencia en cursos nuevos, creá las asignaciones e inscribí los alumnos correspondientes por DNI.

## Pruebas

Con las variables de PHP configuradas como arriba:

```powershell
& $php @phpFlags tests/run.php
```

El ejecutor usa SQLite en memoria y una base temporal para el caso de migración. Los datos de prueba son ficticios. No requiere dependencias de Composer.

## Arquitectura

- `backend/SchoolModel.php` contiene las operaciones del modelo sobre SQLite. `Database.php` aplica la migración.
- `backend/dispatch.php` y `AttendanceView.php` implementan la vista de API y las respuestas JSON. `Rules.php` concentra las validaciones y el estado del límite.
- `frontend/templates/dashboard.php` contiene la plantilla y `frontend/public/` los puntos de entrada y recursos del navegador. Solo se expone el directorio público.
- El [informe de entrega](INFORME.md) documenta la ampliación y su verificación.
