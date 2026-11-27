<?php

declare(strict_types=1);

require __DIR__ . '/Database.php';
require __DIR__ . '/Rules.php';
require __DIR__ . '/SchoolModel.php';
require __DIR__ . '/AttendanceView.php';

function postData(): array
{
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($type !== 'application/json') {
        throw new DomainException('Enviá los datos en formato JSON.', 415);
    }
    $body = file_get_contents('php://input', false, null, 0, 4097);
    if (strlen($body) > 4096) {
        throw new DomainException('La solicitud supera el tamaño permitido.', 413);
    }
    $data = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !str_starts_with(ltrim($body), '{')) {
        throw new DomainException('Enviá un objeto JSON con los datos.', 400);
    }
    return $data;
}

function startSession(): void
{
    $started = session_start([
        'use_strict_mode' => 1,
        'use_only_cookies' => 1,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    if (!$started) {
        throw new RuntimeException('No se pudo iniciar la sesión.');
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function resetSession(?array $user = null): array
{
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('No se pudo renovar la sesión.');
    }
    $_SESSION = ['user' => $user, 'csrf' => bin2hex(random_bytes(32))];
    return $_SESSION;
}

function id(array $data, string $key): int
{
    return Rules::number($data[$key] ?? null, 'la selección indicada');
}

function limit(array $data): int
{
    return Rules::number($data['limit'] ?? null, 'el límite de faltas', 1, 365);
}

try {
    $action = $_GET['action'] ?? '';
    $method = match ($action) {
        'session', 'catalog' => 'GET',
        'login', 'logout', 'subject', 'teacher', 'course', 'enroll', 'class',
        'schedule', 'limit', 'record', 'report' => 'POST',
        default => throw new DomainException('Operación inexistente.', 404),
    };
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        header('Allow: ' . $method);
        throw new DomainException('Método no permitido.', 405);
    }
    startSession();
    if ($action === 'session') {
        AttendanceView::json(['user' => $_SESSION['user'] ?? null, 'csrf' => $_SESSION['csrf']]);
        return;
    }
    $user = $_SESSION['user'] ?? null;
    if ($action !== 'login' && $user === null) {
        throw new DomainException('Iniciá sesión para continuar.', 401);
    }
    $data = [];
    if ($method === 'POST') {
        if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            throw new DomainException('La sesión cambió. Recargá la página.', 403);
        }
        $data = postData();
    }
    if ($action === 'logout') {
        AttendanceView::json(resetSession());
        return;
    }

    $model = new SchoolModel(Database::open());
    if ($action === 'login') {
        try {
            $user = $model->authenticate(
                Rules::username($data['username'] ?? null),
                Rules::password($data['password'] ?? null)
            );
        } catch (DomainException $error) {
            if (in_array($error->getCode(), [401, 422], true)) {
                throw new DomainException('Usuario o contraseña incorrectos.', 401);
            }
            throw $error;
        }
        AttendanceView::json(resetSession($user));
        return;
    }
    if ($action === 'catalog') {
        AttendanceView::json($model->catalog($user));
        return;
    }
    if (in_array($action, ['subject', 'teacher', 'course', 'enroll', 'class', 'schedule', 'limit'], true)
        && $user['role'] !== 'admin'
    ) {
        throw new DomainException('Esta operación requiere una cuenta de administración.', 403);
    }

    switch ($action) {
        case 'subject':
            $model->addSubject(Rules::text($data['name'] ?? null, 'el nombre de la materia'));
            break;
        case 'teacher':
            $model->createAccount(
                Rules::username($data['username'] ?? null),
                Rules::text($data['name'] ?? null, 'el nombre del docente'),
                Rules::password($data['password'] ?? null),
                'docente'
            );
            break;
        case 'course':
            $model->addCourse(
                Rules::text($data['name'] ?? null, 'el nombre del curso'),
                Rules::number($data['year'] ?? null, 'el ciclo lectivo', 1900, 2200)
            );
            break;
        case 'enroll':
            $model->enroll(
                id($data, 'course'),
                Rules::dni($data['dni'] ?? null),
                Rules::text($data['name'] ?? null, 'el nombre del alumno')
            );
            break;
        case 'class':
            $model->addClass(id($data, 'course'), id($data, 'subject'), id($data, 'teacher'), limit($data));
            break;
        case 'schedule':
            [$start, $end] = Rules::hours($data['start'] ?? null, $data['end'] ?? null);
            $model->addSchedule(
                $model->classFor(id($data, 'class'), $user),
                Rules::number($data['weekday'] ?? null, 'el día de la semana', 1, 7),
                $start,
                $end
            );
            break;
        case 'limit':
            $model->setLimit($model->classFor(id($data, 'class'), $user), limit($data));
            break;
        case 'record':
            $status = $data['status'] ?? null;
            $replace = $data['replace'] ?? false;
            if (!in_array($status, Rules::STATUSES, true) || !is_bool($replace)) {
                throw new DomainException('Seleccioná un estado de asistencia válido.', 422);
            }
            $model->record(
                $model->classFor(id($data, 'class'), $user),
                $user['id'],
                Rules::dni($data['dni'] ?? null),
                Rules::date($data['date'] ?? null),
                $status,
                $replace
            );
            break;
        case 'report':
            $from = empty($data['from']) ? '0001-01-01' : Rules::date($data['from']);
            $to = empty($data['to']) ? '9999-12-31' : Rules::date($data['to']);
            if ($from > $to) {
                throw new DomainException('La fecha inicial debe ser anterior o igual a la final.', 422);
            }
            AttendanceView::json($model->report(
                $model->classFor(id($data, 'class'), $user),
                ($data['dni'] ?? '') === '' ? null : Rules::dni($data['dni']),
                $from,
                $to
            ));
            return;
    }
    AttendanceView::json(['message' => 'Cambios guardados.']);
} catch (DomainException $error) {
    AttendanceView::json(['message' => $error->getMessage()], $error->getCode());
} catch (JsonException $error) {
    AttendanceView::json(['message' => 'El JSON recibido no es válido.'], 400);
} catch (Throwable $error) {
    error_log((string) $error);
    AttendanceView::json(['message' => 'No se pudo completar la operación.'], 500);
}
