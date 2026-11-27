# Informe de ampliación del sistema de asistencia

La aplicación original permitía registrar asistencia por DNI y consultar el historial por alumno y materia. La ampliación incorpora cuentas independientes, gestión de cursos y horarios, límites de faltas e informes agregados. Los datos anteriores se conservan para consulta.

## Funcionalidades entregadas

| Funcionalidad | Comportamiento |
| --- | --- |
| Acceso multiusuario | Administración gestiona el catálogo y puede consultar todas las asignaciones. Cada docente inicia su propia sesión y accede a sus cursos y materias asignados. |
| Carga académica | Administración crea alumnos por DNI, docentes, cursos por ciclo lectivo, materias y horarios. La aplicación comprueba los cruces de horarios del curso y del docente. |
| Asistencia | El docente marca presente, tardanza o ausente. La base admite un registro por alumno, asignación y fecha. El mecanismo de corrección actualiza un registro existente. |
| Límite de faltas | Administración define el máximo por curso y materia. Se cuentan las ausencias registradas en el ciclo lectivo y se informa si el alumno está dentro del límite, lo alcanzó o lo superó. |
| Informes | El panel individual muestra los estados y el historial del DNI. El panel total agrega los estados y muestra cuántos alumnos alcanzaron o superaron el límite. El rango de fechas filtra los registros y sus totales. |

En el ejemplo de la captura, la alumna ficticia registra una tardanza y una ausencia. Con un límite de dos faltas, sigue dentro del límite.

![Informe individual de asistencia con datos ficticios](docs/informe-asistencia.png)

## Arquitectura y buenas prácticas

El modelo PHP usa SQLite y consultas parametrizadas. La vista valida las solicitudes, comprueba los permisos y devuelve JSON. La plantilla genera la interfaz HTML, que consume la API mediante JavaScript. Se conserva UTF-8 desde los formularios hasta el almacenamiento y las respuestas.

La migración versionada mantiene las inscripciones y asistencias previas accesibles en **Historial anterior**. Las cuentas guardan contraseñas con `password_hash()`. Las rutas verifican la sesión, el rol, el acceso a la asignación y el token CSRF en solicitudes POST.

Se aplicaron principios de legibilidad de PEP 8, como nombres descriptivos, sangría uniforme y responsabilidades claras. Como PEP 8 corresponde a Python, se utilizó PSR-12 como referencia de formato para PHP. [PEP 8](https://peps.python.org/pep-0008/) · [PSR-12](https://www.php-fig.org/psr/psr-12/)

## Pruebas

El ejecutor `tests/run.php` se corre con PHP y PDO SQLite. Incluye pruebas unitarias para las reglas y pruebas de integración con bases de prueba aisladas. **Resultado: 8 grupos ejecutados, 0 fallos.** Los grupos cubren validaciones, permisos, carga académica, horarios, límites, asistencia, informes y migración.

La prueba HTTP verificó el alta de administración, dos sesiones de docentes, el rechazo de solicitudes sin token y del acceso a cursos ajenos, y el recálculo de los informes tras corregir una falta. En Chrome se verificaron el inicio de sesión, la interfaz docente, el informe individual y el cierre de sesión. Las pruebas usaron datos ficticios.

## Uso de IA y repositorio

Se usó Codex para adaptar el diseño existente, implementar la migración y las funcionalidades, escribir las pruebas y preparar la documentación. Los resultados se comprobaron ejecutando la suite y probando el flujo mediante HTTP y navegador.

El README explica la instalación, la creación del primer administrador y el uso de los módulos. El código, las pruebas y este informe están en la rama de la ampliación. [Repositorio y rama de entrega](https://github.com/NoeGao/VIBECODING/tree/mejora/asistencia-multiusuario)
