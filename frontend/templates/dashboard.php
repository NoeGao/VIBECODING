<?php

$days = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

function e(string|int $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function field(string $name, string $label, string $type = 'text', array $options = []): void
{
    $catalog = $options['catalog'] ?? null;
    $choices = $options['choices'] ?? null;
    unset($options['catalog'], $options['choices']);
    $attributes = '';
    $options['required'] ??= true;
    foreach ($options as $attribute => $value) {
        if ($value !== false) {
            $attributes .= ' ' . e($attribute) . ($value === true ? '' : '="' . e($value) . '"');
        }
    }
    ?>
    <label><?= e($label) ?>
        <?php if ($catalog !== null || $choices !== null) : ?>
            <select name="<?= e($name) ?>"<?= $attributes ?><?php if ($catalog !== null) : ?>
                data-catalog="<?= e($catalog) ?>"<?php endif ?>>
                <?php foreach ($choices ?? [] as $value => $choice) : ?>
                    <option value="<?= e($value) ?>"><?= e($choice) ?></option>
                <?php endforeach ?>
            </select>
        <?php else : ?>
            <input name="<?= e($name) ?>" type="<?= e($type) ?>"<?= $attributes ?>>
        <?php endif ?>
    </label>
    <?php
}

$dni = ['inputmode' => 'numeric', 'pattern' => '[0-9]{7,8}', 'maxlength' => 8];
$limit = ['min' => 1, 'max' => 365, 'value' => 5];
?>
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
        <div id="account" class="account" hidden>
            <span id="identity"></span>
            <button id="logout" type="button">Cerrar sesión</button>
        </div>
    </div>
</header>
<main class="container">
    <noscript><p>Activá JavaScript para usar el sistema.</p></noscript>
    <p id="connection" role="status"></p>
    <section id="signin" class="card login" hidden>
        <h2>Iniciar sesión</h2>
        <form id="login" method="post">
            <?php field('username', 'Usuario', 'text', ['autocomplete' => 'username']); ?>
            <?php field('password', 'Contraseña', 'password', ['autocomplete' => 'current-password']); ?>
            <button>Entrar</button>
            <p role="status"></p>
        </form>
    </section>

    <div id="workspace" hidden>
        <nav class="section-nav" aria-label="Secciones">
            <a href="#registro">Asistencia</a>
            <a href="#informe">Informes</a>
            <a href="#horarios">Horarios</a>
            <a href="#gestion" data-admin hidden>Administración</a>
        </nav>
        <div class="columns">
            <section class="card" id="registro">
                <h2>Registrar asistencia</h2>
                <form id="record" method="post">
                    <?php field('class', 'Curso y materia', options: ['catalog' => 'activeClasses']); ?>
                    <?php field('dni', 'DNI', options: $dni); ?>
                    <?php field('date', 'Fecha de clase', 'date', ['value' => $today]); ?>
                    <?php field('status', 'Estado', options: [
                        'choices' => ['presente' => 'Presente', 'tardanza' => 'Tardanza', 'ausente' => 'Ausente'],
                    ]); ?>
                    <label class="checkbox"><input type="checkbox" name="replace"> Corregir un registro existente</label>
                    <button>Guardar asistencia</button>
                    <p role="status"></p>
                </form>
            </section>
            <section class="card" id="informe">
                <h2>Panel de informes</h2>
                <form id="report" method="post">
                    <?php field('class', 'Curso y materia', options: ['catalog' => 'classes']); ?>
                    <?php field('mode', 'Tipo de informe', options: [
                        'choices' => ['total' => 'Total', 'student' => 'Por alumno'],
                    ]); ?>
                    <div id="report-dni" hidden>
                        <?php field('dni', 'DNI', options: $dni + ['required' => false]); ?>
                    </div>
                    <div class="date-range">
                        <?php field('from', 'Desde', 'date', ['required' => false]); ?>
                        <?php field('to', 'Hasta', 'date', ['required' => false]); ?>
                    </div>
                    <button>Ver informe</button>
                    <p role="status"></p>
                </form>
                <div id="report-result" aria-live="polite" hidden></div>
            </section>
        </div>

        <section class="card section" id="horarios">
            <h2>Horarios</h2>
            <div id="schedule-list"></div>
        </section>

        <section id="gestion" data-admin hidden>
            <h2>Administración</h2>
            <div class="columns">
                <form id="course" class="card" method="post">
                    <h3>Nuevo curso</h3>
                    <?php field('name', 'Curso y división', options: ['maxlength' => 120]); ?>
                    <?php field('year', 'Ciclo lectivo', 'number', [
                        'min' => 1900, 'max' => 2200, 'value' => substr($today, 0, 4),
                    ]); ?>
                    <button>Crear curso</button>
                    <p role="status"></p>
                </form>
                <form id="subject" class="card" method="post">
                    <h3>Nueva materia</h3>
                    <?php field('name', 'Nombre de la materia', options: ['maxlength' => 120]); ?>
                    <button>Crear materia</button>
                    <p role="status"></p>
                </form>
                <form id="teacher" class="card" method="post">
                    <h3>Nuevo docente</h3>
                    <?php field('name', 'Nombre y apellido', options: ['maxlength' => 120]); ?>
                    <?php field('username', 'Usuario', options: ['autocomplete' => 'off', 'maxlength' => 48]); ?>
                    <?php field('password', 'Contraseña', 'password', [
                        'autocomplete' => 'new-password', 'minlength' => 12, 'maxlength' => 72,
                    ]); ?>
                    <button>Crear docente</button>
                    <p role="status"></p>
                </form>
                <form id="enroll" class="card" method="post">
                    <h3>Inscribir alumno</h3>
                    <?php field('course', 'Curso', options: ['catalog' => 'courses']); ?>
                    <?php field('dni', 'DNI', options: $dni); ?>
                    <?php field('name', 'Nombre y apellido', options: ['maxlength' => 120]); ?>
                    <button>Inscribir alumno</button>
                    <p role="status"></p>
                </form>
                <form id="class" class="card" method="post">
                    <h3>Asignar materia y docente</h3>
                    <?php field('course', 'Curso', options: ['catalog' => 'courses']); ?>
                    <?php field('subject', 'Materia', options: ['catalog' => 'subjects']); ?>
                    <?php field('teacher', 'Docente', options: ['catalog' => 'teachers']); ?>
                    <?php field('limit', 'Límite de faltas', 'number', $limit); ?>
                    <button>Crear asignación</button>
                    <p role="status"></p>
                </form>
                <form id="schedule" class="card" method="post">
                    <h3>Nuevo horario</h3>
                    <?php field('class', 'Curso y materia', options: ['catalog' => 'activeClasses']); ?>
                    <?php field('weekday', 'Día', options: ['choices' => $days]); ?>
                    <?php field('start', 'Hora de inicio', 'time'); ?>
                    <?php field('end', 'Hora de fin', 'time'); ?>
                    <button>Agregar horario</button>
                    <p role="status"></p>
                </form>
                <form id="limit" class="card" method="post">
                    <h3>Modificar límite de faltas</h3>
                    <?php field('class', 'Curso y materia', options: ['catalog' => 'classes']); ?>
                    <?php field('limit', 'Nuevo límite', 'number', $limit); ?>
                    <button>Actualizar límite</button>
                    <p role="status"></p>
                </form>
            </div>
            <details class="card section"><summary>Alumnos inscriptos</summary><div id="student-list"></div></details>
            <details class="card section"><summary>Docentes</summary><div id="teacher-list"></div></details>
            <details class="card section"><summary>Cursos</summary><div id="course-list"></div></details>
        </section>
    </div>
</main>
</body>
</html>
