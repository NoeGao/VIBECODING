<?php
declare(strict_types=1);

final class AttendanceModel
{
    private PDO $db;

    public function __construct()
    {
        $directory = __DIR__ . '/data';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo crear el directorio de datos.');
        }
        $this->db = new PDO('sqlite:' . $directory . '/attendance.sqlite');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON');
        $this->db->exec(file_get_contents(__DIR__ . '/schema.sql'));
    }

    private function query(string $sql, array $parameters = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }

    public function subjects(): array
    {
        return $this->query('SELECT id, name FROM subjects ORDER BY name COLLATE NOCASE')->fetchAll();
    }

    public function addSubject(string $name): void
    {
        $result = $this->query('INSERT INTO subjects (name) VALUES (?) ON CONFLICT(name) DO NOTHING', [$name]);
        if ($result->rowCount() === 0) {
            throw new DomainException('Ya existe una materia con ese nombre.', 409);
        }
    }

    public function enroll(int $subject, string $dni, string $name): void
    {
        $this->db->beginTransaction();
        try {
            $this->query('INSERT INTO students (dni, name) VALUES (?, ?) ON CONFLICT(dni) DO NOTHING', [$dni, $name]);
            $student = $this->query('SELECT name FROM students WHERE dni = ?', [$dni])->fetch();
            if ($student['name'] !== $name) {
                throw new DomainException('El DNI ya está registrado con otro nombre. Revisá los datos.', 409);
            }
            $result = $this->query(
                'INSERT INTO enrollments (subject_id, dni) SELECT id, ? FROM subjects WHERE id = ?
                 ON CONFLICT(subject_id, dni) DO NOTHING',
                [$dni, $subject]
            );
            if ($result->rowCount() === 0) {
                if (!$this->query('SELECT 1 FROM subjects WHERE id = ?', [$subject])->fetchColumn()) {
                    throw new DomainException('La materia no existe.', 404);
                }
                throw new DomainException('El alumno ya está inscripto en esa materia.', 409);
            }
            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function record(int $subject, string $dni, string $date, string $status, bool $replace): void
    {
        $result = $replace
            ? $this->query(
                'UPDATE attendance SET status = ? WHERE subject_id = ? AND dni = ? AND class_date = ?',
                [$status, $subject, $dni, $date]
            )
            : $this->query(
                'INSERT INTO attendance (subject_id, dni, class_date, status)
                 SELECT subject_id, dni, ?, ? FROM enrollments WHERE subject_id = ? AND dni = ?
                 ON CONFLICT(subject_id, dni, class_date) DO NOTHING',
                [$date, $status, $subject, $dni]
            );
        if ($result->rowCount() === 0) {
            if (!$this->query('SELECT 1 FROM enrollments WHERE subject_id = ? AND dni = ?', [$subject, $dni])->fetchColumn()) {
                throw new DomainException('El DNI no está inscripto en la materia seleccionada.', 404);
            }
            if ($replace) {
                throw new DomainException('No hay un registro para corregir en la fecha indicada.', 404);
            }
            throw new DomainException('Ya existe un registro para esta fecha. Marcá la opción de corrección para actualizarlo.', 409);
        }
    }

    public function report(int $subject, string $dni): array
    {
        $student = $this->query(
            'SELECT students.name, students.dni, subjects.name AS subject
             FROM enrollments JOIN students USING (dni) JOIN subjects ON subjects.id = enrollments.subject_id
             WHERE enrollments.subject_id = ? AND enrollments.dni = ?',
            [$subject, $dni]
        )->fetch();
        if (!$student) {
            throw new DomainException('El DNI no está inscripto en la materia seleccionada.', 404);
        }
        $records = $this->query(
            'SELECT class_date, status FROM attendance WHERE subject_id = ? AND dni = ? ORDER BY class_date DESC',
            [$subject, $dni]
        )->fetchAll();
        $counts = ['presente' => 0, 'tardanza' => 0, 'ausente' => 0];
        foreach ($records as $record) {
            $counts[$record['status']]++;
        }
        return ['student' => $student, 'records' => $records, 'counts' => $counts];
    }
}
