<?php

declare(strict_types=1);

final class SchoolModel
{
    public function __construct(private PDO $db)
    {
    }

    private function query(string $sql, array $arguments = []): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($arguments);
        return $statement;
    }

    private function unique(string $sql, array $arguments, string $message): void
    {
        if ($this->query($sql, $arguments)->rowCount() === 0) {
            throw new DomainException($message, 409);
        }
    }

    public function createAccount(string $username, string $name, string $password, string $role): void
    {
        $this->unique(
            'INSERT INTO users (username, name, password_hash, role) VALUES (?, ?, ?, ?)
             ON CONFLICT(username) DO NOTHING',
            [$username, $name, password_hash($password, PASSWORD_DEFAULT), $role],
            'Ese usuario ya existe.'
        );
    }

    public function authenticate(string $username, string $password): array
    {
        $user = $this->query('SELECT * FROM users WHERE username = ?', [$username])->fetch();
        $hash = $user['password_hash'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!password_verify($password, $hash) || !$user) {
            throw new DomainException('Usuario o contraseña incorrectos.', 401);
        }
        unset($user['password_hash']);
        return $user;
    }

    public function catalog(array $user): array
    {
        $admin = $user['role'] === 'admin';
        $scope = $admin ? '' : 'WHERE cs.teacher_id = ?';
        $arguments = $admin ? [] : [$user['id']];
        return [
            'classes' => $this->query(
                "SELECT cs.id, course_id, subject_id, teacher_id, absence_limit,
                        c.name AS course, c.school_year, s.name AS subject, u.name AS teacher
                 FROM course_subjects cs JOIN courses c ON c.id = cs.course_id
                 JOIN subjects s ON s.id = cs.subject_id LEFT JOIN users u ON u.id = cs.teacher_id
                 $scope ORDER BY c.school_year DESC, c.name, s.name",
                $arguments
            )->fetchAll(),
            'schedules' => $this->query(
                "SELECT h.*, c.name AS course, c.school_year, s.name AS subject, u.name AS teacher
                 FROM schedules h JOIN course_subjects cs ON cs.id = h.class_id
                 JOIN courses c ON c.id = cs.course_id JOIN subjects s ON s.id = cs.subject_id
                 JOIN users u ON u.id = cs.teacher_id $scope
                 ORDER BY c.school_year DESC, h.weekday, h.starts_at",
                $arguments
            )->fetchAll(),
            'courses' => $admin ? $this->query(
                'SELECT * FROM courses WHERE school_year > 0 ORDER BY school_year DESC, name'
            )->fetchAll() : [],
            'subjects' => $admin ? $this->query('SELECT * FROM subjects ORDER BY name')->fetchAll() : [],
            'teachers' => $admin ? $this->query(
                "SELECT id, name, username FROM users WHERE role = 'docente' ORDER BY name"
            )->fetchAll() : [],
            'students' => $admin ? $this->query(
                'SELECT st.dni, st.name, c.name AS course, c.school_year FROM students st
                 LEFT JOIN course_students sc ON sc.dni = st.dni LEFT JOIN courses c ON c.id = sc.course_id
                 ORDER BY st.name, c.school_year DESC'
            )->fetchAll() : [],
        ];
    }

    public function addSubject(string $name): void
    {
        $this->unique(
            'INSERT INTO subjects (name) VALUES (?) ON CONFLICT(name) DO NOTHING',
            [$name],
            'La materia ya existe.'
        );
    }

    public function addCourse(string $name, int $year): void
    {
        $this->unique(
            'INSERT INTO courses (name, school_year) VALUES (?, ?) ON CONFLICT(name, school_year) DO NOTHING',
            [$name, $year],
            'El curso ya existe en ese ciclo.'
        );
    }

    public function enroll(int $course, string $dni, string $name): void
    {
        $this->write(function () use ($course, $dni, $name): void {
            if (!$this->query('SELECT 1 FROM courses WHERE id = ? AND school_year > 0', [$course])->fetchColumn()) {
                throw new DomainException('El curso no existe.', 404);
            }
            $this->query('INSERT INTO students VALUES (?, ?) ON CONFLICT(dni) DO NOTHING', [$dni, $name]);
            if ($this->query('SELECT name FROM students WHERE dni = ?', [$dni])->fetchColumn() !== $name) {
                throw new DomainException('Ese DNI ya está asociado a otro nombre.', 409);
            }
            $this->unique(
                'INSERT INTO course_students VALUES (?, ?) ON CONFLICT(course_id, dni) DO NOTHING',
                [$course, $dni],
                'El alumno ya está inscripto en el curso.'
            );
        });
    }

    public function addClass(int $course, int $subject, int $teacher, int $limit): void
    {
        $valid = $this->query(
            "SELECT 1 FROM courses c, subjects s, users u
             WHERE c.id = ? AND c.school_year > 0 AND s.id = ? AND u.id = ? AND u.role = 'docente'",
            [$course, $subject, $teacher]
        )->fetchColumn();
        if (!$valid) {
            throw new DomainException('Seleccioná un curso, una materia y un docente existentes.', 422);
        }
        $this->unique(
            'INSERT INTO course_subjects (course_id, subject_id, teacher_id, absence_limit) VALUES (?, ?, ?, ?)
             ON CONFLICT(course_id, subject_id) DO NOTHING',
            [$course, $subject, $teacher, $limit],
            'La materia ya está asignada al curso.'
        );
    }

    private function write(callable $operation): void
    {
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $operation();
            $this->db->exec('COMMIT');
        } catch (Throwable $error) {
            $this->db->exec('ROLLBACK');
            throw $error;
        }
    }

    public function classFor(int $id, array $user): array
    {
        $class = $this->query(
            'SELECT cs.*, c.school_year, c.name AS course, s.name AS subject FROM course_subjects cs
             JOIN courses c ON c.id = cs.course_id JOIN subjects s ON s.id = cs.subject_id WHERE cs.id = ?',
            [$id]
        )->fetch();
        if (!$class || ($user['role'] !== 'admin' && $class['teacher_id'] !== $user['id'])) {
            throw new DomainException('La asignación no está disponible para tu cuenta.', 404);
        }
        return $class;
    }

    public function setLimit(array $class, int $limit): void
    {
        $this->query('UPDATE course_subjects SET absence_limit = ? WHERE id = ?', [$limit, $class['id']]);
    }

    public function addSchedule(array $class, int $day, string $start, string $end): void
    {
        if ($class['school_year'] === 0) {
            throw new DomainException('El historial anterior es de solo lectura para horarios.', 422);
        }
        $this->write(function () use ($class, $day, $start, $end): void {
            $overlap = $this->query(
                'SELECT 1 FROM schedules h JOIN course_subjects cs ON cs.id = h.class_id
                 JOIN courses c ON c.id = cs.course_id
                 WHERE c.school_year = ? AND h.weekday = ? AND h.starts_at < ? AND h.ends_at > ?
                 AND (cs.teacher_id = ? OR cs.course_id = ?)',
                [$class['school_year'], $day, $end, $start, $class['teacher_id'], $class['course_id']]
            )->fetchColumn();
            if ($overlap) {
                throw new DomainException('El horario se superpone con otro del docente o del curso.', 409);
            }
            $this->unique(
                'INSERT INTO schedules (class_id, weekday, starts_at, ends_at) VALUES (?, ?, ?, ?)
                 ON CONFLICT(class_id, weekday) DO NOTHING',
                [$class['id'], $day, $start, $end],
                'Ya hay un horario para esa materia en ese día.'
            );
        });
    }

    private function roster(array $class): array
    {
        if ($class['school_year'] === 0) {
            return $this->query(
                'SELECT st.dni, st.name FROM enrollments e JOIN students st USING (dni)
                 WHERE e.subject_id = ? ORDER BY st.name, st.dni',
                [$class['subject_id']]
            )->fetchAll();
        }
        return $this->query(
            'SELECT st.dni, st.name FROM course_students cs JOIN students st USING (dni)
             WHERE cs.course_id = ? ORDER BY st.name, st.dni',
            [$class['course_id']]
        )->fetchAll();
    }

    public function record(array $class, int $actor, string $dni, string $date, string $status, bool $replace): void
    {
        if ($class['school_year'] === 0) {
            throw new DomainException('El historial anterior se conserva para consulta.', 422);
        }
        if ((int) substr($date, 0, 4) !== $class['school_year']) {
            throw new DomainException('La fecha debe pertenecer al ciclo lectivo del curso.', 422);
        }
        if (!$this->query(
            'SELECT 1 FROM course_students WHERE course_id = ? AND dni = ?',
            [$class['course_id'], $dni]
        )->fetchColumn()) {
            throw new DomainException('El alumno no está inscripto en el curso.', 404);
        }
        if ($replace) {
            $changed = $this->query(
                'UPDATE class_attendance SET status = ?, recorded_by = ? WHERE class_id = ? AND dni = ?
                 AND class_date = ?',
                [$status, $actor, $class['id'], $dni, $date]
            )->rowCount();
            if ($changed === 0) {
                throw new DomainException('No hay un registro para corregir en esa fecha.', 404);
            }
            return;
        }
        $this->unique(
            'INSERT INTO class_attendance (class_id, course_id, dni, class_date, status, recorded_by)
             VALUES (?, ?, ?, ?, ?, ?) ON CONFLICT(class_id, dni, class_date) DO NOTHING',
            [$class['id'], $class['course_id'], $dni, $date, $status, $actor],
            'Ya existe un registro para ese día. Usá la opción de corrección.'
        );
    }

    public function report(array $class, ?string $dni, string $from, string $to): array
    {
        $students = array_column($this->roster($class), null, 'dni');
        if ($dni !== null && !isset($students[$dni])) {
            throw new DomainException('El alumno no está inscripto en esta materia y curso.', 404);
        }
        $empty = array_fill_keys(Rules::STATUSES, 0);
        $totals = $empty;
        $details = [];
        $absences = array_column($this->query(
            "SELECT dni, COUNT(*) AS total FROM class_attendance
             WHERE class_id = ? AND status = 'ausente' GROUP BY dni",
            [$class['id']]
        )->fetchAll(), 'total', 'dni');
        foreach ($this->query(
            'SELECT dni, class_date, status FROM class_attendance
             WHERE class_id = ? AND class_date BETWEEN ? AND ? ORDER BY class_date DESC, dni',
            [$class['id'], $from, $to]
        )->fetchAll() as $record) {
            $totals[$record['status']]++;
            if ($record['dni'] === $dni) {
                $details[] = $record;
            }
        }
        $counts = $dni === null ? $totals : $empty;
        foreach ($details as $record) {
            $counts[$record['status']]++;
        }
        $limit = $class['absence_limit'];
        $reached = 0;
        $exceeded = 0;
        foreach ($students as $student) {
            $count = $absences[$student['dni']] ?? 0;
            $reached += (int) ($count === $limit);
            $exceeded += (int) ($count > $limit);
        }
        $cycleAbsences = $dni === null ? null : ($absences[$dni] ?? 0);
        return [
            'class' => $class,
            'student' => $dni === null ? null : $students[$dni],
            'counts' => $counts,
            'records' => $details,
            'students' => count($students),
            'reached' => $reached,
            'exceeded' => $exceeded,
            'cycleAbsences' => $cycleAbsences,
            'state' => $cycleAbsences === null ? null : Rules::absenceState($cycleAbsences, $limit),
        ];
    }
}
