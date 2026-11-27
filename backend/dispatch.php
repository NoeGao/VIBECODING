<?php
declare(strict_types=1);

require __DIR__ . '/AttendanceModel.php';
require __DIR__ . '/AttendanceView.php';

function requiredText(array $data, string $field, string $label): string
{
    $value = $data[$field] ?? null;
    if (!is_string($value) || strlen($value) > 480 || !preg_match('/\A[^\p{C}]{1,120}\z/u', trim($value))) {
        throw new DomainException("Ingresá un valor válido para $label (hasta 120 caracteres).", 422);
    }
    return trim($value);
}

function subjectId(array $data): int
{
    $value = $data['subject'] ?? null;
    $id = is_int($value) || is_string($value)
        ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
    if ($id === false) {
        throw new DomainException('Seleccioná una materia válida.', 422);
    }
    return $id;
}

function studentDni(array $data): string
{
    $dni = $data['dni'] ?? null;
    if (!is_string($dni) || !preg_match('/\A[0-9]{7,8}\z/', $dni)) {
        throw new DomainException('Ingresá un DNI de 7 u 8 dígitos, sin puntos.', 422);
    }
    return $dni;
}

try {
    $action = $_GET['action'] ?? '';
    $method = match ($action) {
        'subjects', 'report' => 'GET',
        'add-subject', 'enroll', 'record' => 'POST',
        default => throw new DomainException('Operación inexistente.', 404),
    };
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        throw new DomainException('Método no permitido.', 405);
    }

    $data = $_GET;
    if ($method === 'POST') {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        if ($type !== 'application/json') {
            throw new DomainException('Enviá los datos en formato JSON.', 415);
        }
        $body = file_get_contents('php://input', false, null, 0, 4097);
        if (strlen($body) > 4096) {
            throw new DomainException('La solicitud supera el tamaño permitido.', 413);
        }
        $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($data) || array_is_list($data)) {
            throw new DomainException('Enviá un objeto JSON con los datos.', 400);
        }
    }

    $model = new AttendanceModel();
    switch ($action) {
        case 'subjects':
            AttendanceView::json(['subjects' => $model->subjects()]);
            break;
        case 'add-subject':
            $model->addSubject(requiredText($data, 'name', 'el nombre de la materia'));
            AttendanceView::json(['message' => 'Materia creada.'], 201);
            break;
        case 'enroll':
            $model->enroll(subjectId($data), studentDni($data), requiredText($data, 'name', 'el nombre del alumno'));
            AttendanceView::json(['message' => 'Alumno inscripto.'], 201);
            break;
        case 'record':
            $date = $data['date'] ?? null;
            $status = $data['status'] ?? null;
            $replace = $data['replace'] ?? false;
            if (!is_string($date) || !preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                throw new DomainException('Ingresá una fecha de clase válida.', 422);
            }
            if (!in_array($status, ['presente', 'tardanza', 'ausente'], true) || !is_bool($replace)) {
                throw new DomainException('Seleccioná un estado válido e indicá si vas a corregir un registro.', 422);
            }
            $model->record(subjectId($data), studentDni($data), $date, $status, $replace);
            AttendanceView::json(['message' => 'Asistencia guardada.']);
            break;
        case 'report':
            AttendanceView::json($model->report(subjectId($data), studentDni($data)));
            break;
    }
} catch (DomainException $error) {
    AttendanceView::json(['message' => $error->getMessage()], $error->getCode());
} catch (JsonException $error) {
    AttendanceView::json(['message' => 'El JSON recibido no es válido.'], 400);
} catch (Throwable $error) {
    error_log((string) $error);
    AttendanceView::json(['message' => 'No se pudo completar la operación.'], 500);
}
