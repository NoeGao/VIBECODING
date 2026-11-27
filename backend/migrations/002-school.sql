CREATE TABLE users (
    id INTEGER PRIMARY KEY,
    username TEXT NOT NULL UNIQUE COLLATE NOCASE,
    name TEXT NOT NULL,
    password_hash TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('admin', 'docente'))
);

CREATE TABLE courses (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL COLLATE NOCASE,
    school_year INTEGER NOT NULL CHECK (school_year = 0 OR school_year BETWEEN 1900 AND 2200),
    UNIQUE (name, school_year)
);

CREATE TABLE course_students (
    course_id INTEGER NOT NULL REFERENCES courses(id),
    dni TEXT NOT NULL REFERENCES students(dni),
    PRIMARY KEY (course_id, dni)
);

CREATE TABLE course_subjects (
    id INTEGER PRIMARY KEY,
    course_id INTEGER NOT NULL REFERENCES courses(id),
    subject_id INTEGER NOT NULL REFERENCES subjects(id),
    teacher_id INTEGER REFERENCES users(id),
    absence_limit INTEGER NOT NULL CHECK (absence_limit BETWEEN 1 AND 365),
    UNIQUE (course_id, subject_id),
    UNIQUE (id, course_id)
);

CREATE TABLE schedules (
    id INTEGER PRIMARY KEY,
    class_id INTEGER NOT NULL REFERENCES course_subjects(id),
    weekday INTEGER NOT NULL CHECK (weekday BETWEEN 1 AND 7),
    starts_at TEXT NOT NULL,
    ends_at TEXT NOT NULL CHECK (ends_at > starts_at),
    UNIQUE (class_id, weekday)
);

CREATE TABLE class_attendance (
    class_id INTEGER NOT NULL,
    course_id INTEGER NOT NULL,
    dni TEXT NOT NULL,
    class_date TEXT NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('presente', 'tardanza', 'ausente')),
    recorded_by INTEGER REFERENCES users(id),
    PRIMARY KEY (class_id, dni, class_date),
    FOREIGN KEY (class_id, course_id) REFERENCES course_subjects(id, course_id),
    FOREIGN KEY (course_id, dni) REFERENCES course_students(course_id, dni)
);

CREATE INDEX class_attendance_by_date ON class_attendance (class_id, class_date);

INSERT INTO courses (name, school_year)
SELECT 'Historial anterior', 0
WHERE EXISTS (SELECT 1 FROM enrollments);

INSERT INTO course_students (course_id, dni)
SELECT courses.id, enrollments.dni
FROM courses CROSS JOIN enrollments
WHERE courses.school_year = 0
GROUP BY courses.id, enrollments.dni;

INSERT INTO course_subjects (course_id, subject_id, absence_limit)
SELECT courses.id, enrollments.subject_id, 5
FROM courses CROSS JOIN enrollments
WHERE courses.school_year = 0
GROUP BY courses.id, enrollments.subject_id;

INSERT INTO class_attendance (class_id, course_id, dni, class_date, status)
SELECT course_subjects.id, course_subjects.course_id, attendance.dni, attendance.class_date, attendance.status
FROM attendance
JOIN course_subjects USING (subject_id)
JOIN courses ON courses.id = course_subjects.course_id AND courses.school_year = 0;
