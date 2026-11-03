<?php

declare(strict_types=1);

namespace JuegosTenerife\Services\Support;

/**
 * Los días y los horarios de entrenamiento se guardan en un solo texto libre (`training_days`),
 * porque muchas entidades tienen horarios distintos según el día o el grupo. `training_hours`
 * solo conserva datos antiguos hasta ejecutar la migración 010.
 */
final class TrainingSchedule
{
    public static function combine(?string $days, ?string $hours): ?string
    {
        $parts = array_filter([trim((string) $days), trim((string) $hours)], static fn(string $part): bool => $part !== '');

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** @return list<string> */
    public static function lines(?string $days, ?string $hours): array
    {
        $lines = preg_split('/\R/u', (string) self::combine($days, $hours)) ?: [];

        return array_values(array_filter(array_map('trim', $lines), static fn(string $line): bool => $line !== ''));
    }
}
