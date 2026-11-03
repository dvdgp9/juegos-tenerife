-- Une "Días" y "Horarios" de entrenamiento en un solo texto libre de varias líneas.
-- Ejecutar antes de desplegar el campo único de horarios: sin ella, el campo sigue limitado a
-- 255 caracteres y guardar un horario largo desde el panel daría error.
-- La columna training_hours se conserva vacía por seguridad; no se borra.
SET NAMES utf8mb4;

ALTER TABLE entities
    MODIFY COLUMN training_days TEXT NULL;

UPDATE entities
SET training_days = CASE
        WHEN training_days IS NULL OR TRIM(training_days) = '' THEN TRIM(training_hours)
        ELSE CONCAT(TRIM(training_days), ', ', TRIM(training_hours))
    END,
    training_hours = NULL
WHERE training_hours IS NOT NULL AND TRIM(training_hours) <> '';
