<?php

declare(strict_types=1);

final class Rules
{
    public const STATUSES = ['presente', 'tardanza', 'ausente'];

    public static function text(mixed $value, string $label): string
    {
        if (!is_string($value) || strlen($value) > 480 || !preg_match('/\A[^\p{C}]{1,120}\z/u', trim($value))) {
            throw new DomainException("Ingresá un valor válido para $label.", 422);
        }
        return trim($value);
    }

    public static function number(mixed $value, string $label, int $min = 1, int $max = PHP_INT_MAX): int
    {
        $number = is_int($value) || is_string($value)
            ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]])
            : false;
        if ($number === false) {
            throw new DomainException("Ingresá un valor válido para $label.", 422);
        }
        return $number;
    }

    public static function dni(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/\A[0-9]{7,8}\z/', $value)) {
            throw new DomainException('Ingresá un DNI de 7 u 8 dígitos, sin puntos.', 422);
        }
        return $value;
    }

    public static function date(mixed $value): string
    {
        if (
            !is_string($value) || !preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
        ) {
            throw new DomainException('Ingresá una fecha válida.', 422);
        }
        return $value;
    }

    public static function hours(mixed $start, mixed $end): array
    {
        $pattern = '/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/';
        if (!is_string($start) || !is_string($end) || !preg_match($pattern, $start)
            || !preg_match($pattern, $end) || $start >= $end
        ) {
            throw new DomainException('El horario de fin debe ser posterior al de inicio.', 422);
        }
        return [$start, $end];
    }

    public static function username(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/\A[a-zA-Z0-9_.-]{3,48}\z/', $value)) {
            throw new DomainException('Usá de 3 a 48 letras, números, puntos, guiones o guiones bajos.', 422);
        }
        return strtolower($value);
    }

    public static function password(mixed $value): string
    {
        if (!is_string($value) || strlen($value) < 12 || strlen($value) > 72 || str_contains($value, "\0")) {
            throw new DomainException('La contraseña debe tener entre 12 y 72 bytes.', 422);
        }
        return $value;
    }

    public static function absenceState(int $absences, int $limit): string
    {
        return match ($absences <=> $limit) {
            -1 => 'Dentro del límite',
            0 => 'Límite alcanzado',
            1 => 'Límite superado',
        };
    }
}
