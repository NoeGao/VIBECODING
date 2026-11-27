<!doctype html>
<html lang="es-AR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asistencia por materia</title>
    <link rel="stylesheet" href="style.css">
    <script src="app.js" defer></script>
</head>
<body>
    <header class="header">
        <div class="container">
            <h1>Asistencia por materia</h1>
            <nav aria-label="Secciones">
                <a href="#registro">Registrar</a>
                <a href="#informe">Consultar informe</a>
                <a href="#gestion">Gestionar materias y alumnos</a>
            </nav>
        </div>
    </header>
    <main class="container">
        <noscript><p>Activá JavaScript para registrar y consultar asistencia.</p></noscript>
        <p id="catalog-message" role="status"></p>
        <div class="columns">
            <section class="card" id="registro">
                <h2>Registrar asistencia</h2>
                <form id="record" method="post">
                    <label>Materia <select name="subject" required></select></label>
                    <label>DNI <input name="dni" required inputmode="numeric" maxlength="8" pattern="[0-9]{7,8}" title="7 u 8 dígitos, sin puntos"></label>
                    <label>Fecha de clase <input type="date" name="date" value="<?= $today ?>" required></label>
                    <label>Estado
                        <select name="status" required>
                            <option value="presente">Presente</option>
                            <option value="tardanza">Tardanza</option>
                            <option value="ausente">Ausente</option>
                        </select>
                    </label>
                    <label class="checkbox"><input type="checkbox" name="replace"> Corregir un registro existente</label>
                    <button type="submit" disabled>Guardar asistencia</button>
                    <p role="status"></p>
                </form>
            </section>
            <section class="card" id="informe">
                <h2>Informe por alumno</h2>
                <form id="report" method="post">
                    <label>Materia <select name="subject" required></select></label>
                    <label>DNI <input name="dni" required inputmode="numeric" maxlength="8" pattern="[0-9]{7,8}" title="7 u 8 dígitos, sin puntos"></label>
                    <button type="submit" disabled>Ver informe</button>
                    <p role="status"></p>
                </form>
                <div id="report-result" hidden>
                    <h3 id="report-name"></h3>
                    <dl id="counts"></dl>
                    <p id="no-records" hidden>El alumno aún no tiene registros de asistencia en esta materia.</p>
                    <table>
                        <caption>Historial de asistencia</caption>
                        <thead><tr><th scope="col">Fecha</th><th scope="col">Estado</th></tr></thead>
                        <tbody id="records"></tbody>
                    </table>
                </div>
            </section>
        </div>
        <section id="gestion">
            <h2>Gestionar materias y alumnos</h2>
            <div class="columns">
                <form id="add-subject" class="card" method="post">
                    <h3>Nueva materia</h3>
                    <label>Nombre de la materia <input name="name" maxlength="120" required></label>
                    <button type="submit">Crear materia</button>
                    <p role="status"></p>
                </form>
                <form id="enroll" class="card" method="post">
                    <h3>Inscribir alumno</h3>
                    <label>Materia <select name="subject" required></select></label>
                    <label>DNI <input name="dni" required inputmode="numeric" maxlength="8" pattern="[0-9]{7,8}" title="7 u 8 dígitos, sin puntos"></label>
                    <label>Nombre y apellido <input name="name" maxlength="120" required></label>
                    <button type="submit" disabled>Inscribir alumno</button>
                    <p role="status"></p>
                </form>
            </div>
        </section>
    </main>
</body>
</html>
