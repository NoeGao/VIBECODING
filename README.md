# Asistencia por materia

Aplicación local en PHP para gestionar materias, inscribir alumnos por DNI y registrar su asistencia a cada clase. La interfaz y la API usan UTF-8.

## Puesta en marcha

Se requiere PHP 8.2 o superior con PDO y la extensión `pdo_sqlite` habilitada. Ejecutá el siguiente comando desde la raíz del proyecto.

```powershell
php -S 127.0.0.1:8000 -t frontend/public
```

Si estás en Windows y usás el PHP portátil disponible en `.php-runtime`, ejecutá:

```powershell
.\.php-runtime\php.exe -d "extension_dir=.php-runtime/ext" -d extension=pdo_sqlite -S 127.0.0.1:8000 -t frontend/public
```

Abrí [la aplicación](http://127.0.0.1:8000/). La base SQLite se crea al acceder por primera vez y se guarda en `backend/data/attendance.sqlite`. El proceso de PHP necesita permiso de escritura allí. La aplicación es de uso local y carece de autenticación.

## Uso

1. En **Gestionar materias y alumnos**, creá una materia e inscribí a un alumno con su nombre completo y DNI de 7 u 8 dígitos sin puntos. Si ya está inscripto en otra materia, usá el mismo nombre.
2. En **Registrar asistencia**, elegí la materia, ingresá el DNI y la fecha de clase, seleccioná **Presente**, **Tardanza** o **Ausente** y guardá. Para ajustar un registro existente, marcá la opción de corrección. Cada fecha admite un registro por alumno y materia. Las ausencias se cargan de forma explícita.
3. En **Informe por alumno**, elegí la materia e ingresá el DNI. El informe muestra los totales por estado y el historial ordenado por fecha, con la más reciente primero.

## Tres mejoras implementadas

La carpeta de trabajo estaba vacía. Las mejoras se aplicaron durante la implementación inicial.

| Mejora | Implementación |
| --- | --- |
| Separar la interfaz y el backend con MVT | El modelo PHP maneja la persistencia, la vista PHP valida las solicitudes y entrega respuestas JSON, y la plantilla PHP genera la interfaz. El navegador consulta la API con JavaScript. |
| Proteger la integridad de los registros | El backend valida DNI, fecha y estado. SQLite exige una inscripción y un único registro por materia, alumno y fecha. La corrección se solicita explícitamente y se usan consultas parametrizadas. |
| Simplificar la consulta de asistencia | El informe por DNI y materia muestra totales y detalle por fecha, incluidos alumnos inscriptos que todavía carecen de registros. |

## Estructura

- `backend/AttendanceModel.php` y `schema.sql` implementan el modelo y sus restricciones.
- `backend/dispatch.php` y `AttendanceView.php` implementan la vista de API, desde el despacho de solicitudes hasta su representación JSON.
- `frontend/templates/dashboard.php` es la plantilla HTML.
- `frontend/public/` contiene los puntos de entrada, los estilos y el JavaScript. Es el único directorio que el servidor expone.
