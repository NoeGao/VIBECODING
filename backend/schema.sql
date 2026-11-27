CREATE TABLE IF NOT EXISTS subjects (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS students (
    dni TEXT PRIMARY KEY,
    name TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS enrollments (
    subject_id INTEGER NOT NULL REFERENCES subjects(id),
    dni TEXT NOT NULL REFERENCES students(dni),
    PRIMARY KEY (subject_id, dni)
);

CREATE TABLE IF NOT EXISTS attendance (
    subject_id INTEGER NOT NULL,
    dni TEXT NOT NULL,
    class_date TEXT NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('presente', 'tardanza', 'ausente')),
    PRIMARY KEY (subject_id, dni, class_date),
    FOREIGN KEY (subject_id, dni) REFERENCES enrollments(subject_id, dni)
);
