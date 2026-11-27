<?php

declare(strict_types=1);

require dirname(__DIR__) . '/backend/Database.php';
require dirname(__DIR__) . '/backend/Rules.php';
require dirname(__DIR__) . '/backend/SchoolModel.php';

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Esperado: ' . var_export($expected, true) . '; obtenido: ' . var_export($actual, true));
    }
}

function rejects(int $code, callable $operation): void
{
    try {
        $operation();
    } catch (DomainException $error) {
        same($code, $error->getCode());
        return;
    }
    throw new RuntimeException("La operación debía ser rechazada con $code.");
}

function school(): SchoolModel
{
    $model = new SchoolModel(Database::open(':memory:'));
    $model->createAccount('admin', 'Administración', 'Prueba-admin-2026', 'admin');
    $model->createAccount('docente', 'María López', 'Prueba-docente-2026', 'docente');
    $model->addCourse('3.º A', 2026);
    $model->addSubject('Matemática');
    $model->addClass(1, 1, 2, 5);
    $model->enroll(1, '01234567', 'Ana Núñez');
    return $model;
}

$suites = [
    'Reglas de entrada y UTF-8' => static function (): void {
        same('Álgebra', Rules::text(' Álgebra ', 'materia'));
        same('01234567', Rules::dni('01234567'));
        rejects(422, static fn () => Rules::dni('12.345.678'));
        rejects(422, static fn () => Rules::text("Línea\nsegunda", 'nombre'));
        rejects(422, static fn () => Rules::number(true, 'límite', 1, 365));
        rejects(422, static fn () => Rules::number(366, 'límite', 1, 365));
        rejects(422, static fn () => Rules::password('corta'));
        same('2028-02-29', Rules::date('2028-02-29'));
        rejects(422, static fn () => Rules::date('2026-02-29'));
    },
    'Usuarios y permisos' => static function (): void {
        $model = school();
        $teacher = $model->authenticate('DOCENTE', 'Prueba-docente-2026');
        same(['id' => 2, 'username' => 'docente', 'name' => 'María López', 'role' => 'docente'], $teacher);
        rejects(401, static fn () => $model->authenticate('docente', 'contraseña errónea'));
        rejects(401, static fn () => $model->authenticate('inexistente', 'contraseña errónea'));
        rejects(409, static fn () => $model->createAccount('docente', 'Repetido', 'Prueba-2026-dup', 'docente'));
        same(1, $model->classFor(1, $teacher)['id']);
        rejects(404, static fn () => $model->classFor(1, ['id' => 3, 'role' => 'docente']));
        same([], $model->catalog(['id' => 3, 'role' => 'docente'])['classes']);
        same([], $model->catalog($teacher)['students']);
        same('admin', $model->authenticate('admin', 'Prueba-admin-2026')['role']);
    },
    'Alumnos, docentes, cursos y asignaciones' => static function (): void {
        $model = school();
        rejects(409, static fn () => $model->enroll(1, '01234567', 'Otra niña'));
        rejects(409, static fn () => $model->enroll(1, '01234567', 'Ana Núñez'));
        rejects(404, static fn () => $model->enroll(100, '99999999', 'Inexistente'));
        rejects(409, static fn () => $model->addCourse('3.º a', 2026));
        $model->addCourse('3.º A', 2027);
        $model->enroll(2, '01234567', 'Ana Núñez');
        rejects(422, static fn () => $model->addClass(2, 1, 1, 5));
        $model->addClass(2, 1, 2, 5);
        rejects(409, static fn () => $model->addClass(2, 1, 2, 5));
        $catalog = $model->catalog(['id' => 1, 'role' => 'admin']);
        same(2, count($catalog['students']));
        same(1, count($catalog['teachers']));
        same(2, count($catalog['courses']));
        same(2, count($catalog['classes']));
    },
    'Horarios y solapamientos' => static function (): void {
        $model = school();
        $admin = ['id' => 1, 'role' => 'admin'];
        $class = $model->classFor(1, $admin);
        same(['08:00', '09:00'], Rules::hours('08:00', '09:00'));
        rejects(422, static fn () => Rules::hours('10:00', '09:00'));
        $model->addSchedule($class, 1, '08:00', '09:00');
        rejects(409, static fn () => $model->addSchedule($class, 1, '10:00', '11:00'));
        $model->addCourse('3.º B', 2026);
        $model->addClass(2, 1, 2, 5);
        $other = $model->classFor(2, $admin);
        rejects(409, static fn () => $model->addSchedule($other, 1, '08:30', '09:30'));
        $model->addSchedule($other, 1, '09:00', '10:00');
        $model->createAccount('otro', 'Otro docente', 'Prueba-docente-2', 'docente');
        $model->addSubject('Historia');
        $model->addClass(1, 2, 3, 5);
        rejects(409, static fn () => $model->addSchedule($model->classFor(3, $admin), 1, '08:30', '09:30'));
        same(2, count($model->catalog($admin)['schedules']));
    },
    'Regla del límite de faltas' => static function (): void {
        same('Dentro del límite', Rules::absenceState(4, 5));
        same('Límite alcanzado', Rules::absenceState(5, 5));
        same('Límite superado', Rules::absenceState(6, 5));
    },
    'Registro y corrección de asistencia' => static function (): void {
        $model = school();
        $class = $model->classFor(1, ['id' => 2, 'role' => 'docente']);
        rejects(404, static fn () => $model->record($class, 2, '99999999', '2026-04-07', 'presente', false));
        rejects(422, static fn () => $model->record($class, 2, '01234567', '2027-04-07', 'presente', false));
        rejects(404, static fn () => $model->record($class, 2, '01234567', '2026-04-07', 'presente', true));
        $model->record($class, 2, '01234567', '2026-04-07', 'ausente', false);
        rejects(409, static fn () => $model->record($class, 2, '01234567', '2026-04-07', 'presente', false));
        $model->record($class, 2, '01234567', '2026-04-07', 'presente', true);
        same(0, $model->report($class, '01234567', '2026-01-01', '2026-12-31')['cycleAbsences']);
    },
    'Informes por alumno y total' => static function (): void {
        $model = school();
        $model->enroll(1, '12345678', 'Segundo alumno');
        $teacher = ['id' => 2, 'role' => 'docente'];
        $class = $model->classFor(1, $teacher);
        $dni = '01234567';
        $model->record($class, 2, $dni, '2026-03-01', 'ausente', false);
        $model->record($class, 2, $dni, '2026-04-01', 'ausente', false);
        $model->record($class, 2, $dni, '2026-04-02', 'tardanza', false);
        $model->record($class, 2, '12345678', '2026-04-02', 'presente', false);
        $model->setLimit($class, 2);
        $class = $model->classFor(1, $teacher);
        $individual = $model->report($class, $dni, '2026-04-01', '2026-04-30');
        same('Ana Núñez', $individual['student']['name']);
        same('Límite alcanzado', $individual['state']);
        same(2, $individual['cycleAbsences']);
        same(['presente' => 0, 'tardanza' => 1, 'ausente' => 1], $individual['counts']);
        same('2026-04-02', $individual['records'][0]['class_date']);
        $total = $model->report($class, null, '2026-04-01', '2026-04-30');
        same(['presente' => 1, 'tardanza' => 1, 'ausente' => 1], $total['counts']);
        same(2, $total['students']);
        same(1, $total['reached']);
        same(0, $total['exceeded']);
        same([], $model->report($class, $dni, '2026-05-01', '2026-05-31')['records']);
        rejects(404, static fn () => $model->report($class, '99999999', '2026-01-01', '2026-12-31'));
    },
    'Migración del historial anterior' => static function (): void {
        $file = tempnam(sys_get_temp_dir(), 'asistencia-');
        try {
            $db = new PDO('sqlite:' . $file);
            $db->exec(file_get_contents(dirname(__DIR__) . '/backend/schema.sql'));
            $db->exec("INSERT INTO subjects VALUES (1, 'Matemática'), (2, 'Historia')");
            $db->exec("INSERT INTO students VALUES ('01234567', 'Ana Núñez'), ('12345678', 'Otro alumno')");
            $db->exec("INSERT INTO enrollments VALUES (1, '01234567'), (2, '12345678')");
            $db->exec("INSERT INTO attendance VALUES (1, '01234567', '2026-03-05', 'ausente')");
            $db = null;
            $model = new SchoolModel(Database::open($file));
            $again = Database::open($file);
            same(2, $again->query('PRAGMA user_version')->fetchColumn());
            same(1, $again->query('SELECT COUNT(*) FROM class_attendance')->fetchColumn());
            $admin = ['id' => 1, 'role' => 'admin'];
            $class = $model->classFor(1, $admin);
            $result = $model->report($class, '01234567', '2026-01-01', '2026-12-31');
            same('ausente', $result['records'][0]['status']);
            same(1, $result['students']);
            rejects(404, static fn () => $model->report($class, '12345678', '2026-01-01', '2026-12-31'));
            $again = $model = null;
        } finally {
            unlink($file);
        }
    },
];

$failures = 0;
foreach ($suites as $name => $suite) {
    try {
        $suite();
        echo "OK   $name\n";
    } catch (Throwable $error) {
        $failures++;
        fwrite(STDERR, "ERROR $name. {$error->getMessage()}\n{$error->getTraceAsString()}\n");
    }
}

printf("%d grupos, %d fallos.\n", count($suites), $failures);
exit($failures > 0 ? 1 : 0);
