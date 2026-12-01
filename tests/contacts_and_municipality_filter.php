<?php

declare(strict_types=1);

/**
 * Pruebas de dos peticiones de diciembre de 2026:
 *
 *  1. El teléfono y el correo de la persona de contacto no deben salir en los datos
 *     generales de la entidad, solo en su propio bloque.
 *  2. El filtro por municipio debe casar tanto con el domicilio de la entidad como con
 *     el municipio de las instalaciones donde entrena.
 *
 * Uso: php tests/contacts_and_municipality_filter.php [nombre_base_de_datos]
 *
 * Crea una entidad y una instalación de prueba y limpia al terminar.
 */

use JuegosTenerife\Core\Database;
use JuegosTenerife\Core\View;
use JuegosTenerife\Models\EntityRepository;

require dirname(__DIR__) . '/vendor/autoload.php';

$database = $argv[1] ?? 'juegos_tenerife_test';
$_ENV['DB_DATABASE'] = $database;
$_ENV['DB_HOST'] = getenv('DB_HOST') ?: 'localhost';
$_ENV['DB_USERNAME'] = getenv('DB_USERNAME') ?: (string) getenv('USER');
$_ENV['DB_PASSWORD'] = getenv('DB_PASSWORD') ?: '';

if (!str_contains($database, 'test')) {
    fwrite(STDERR, "Por seguridad, la base de datos debe llevar 'test' en el nombre.\n");
    exit(1);
}

try {
    $pdo = Database::connection();
} catch (Throwable $throwable) {
    fwrite(STDERR, 'No se pudo conectar a ' . $database . ': ' . $throwable->getMessage() . "\n");
    exit(1);
}

const ENTITY_SLUG = 'zzz-test-club-contactos';
const FACILITY_SLUG = 'zzz-test-terrero-matanza';

const HOME_SLUG = 'san-cristobal-de-la-laguna';
const TRAINING_SLUG = 'la-matanza-de-acentejo';
const OTHER_SLUG = 'adeje';

const ENTITY_EMAIL = 'zzz-colectivo@example.test';
const PERSON_EMAIL = 'zzz-presidente@example.test';
const ENTITY_PHONE = '633000111';
const PERSON_PHONE = '603000222';

$failures = [];
$checks = 0;

function check(string $description, bool $condition, string $detail = ''): void
{
    global $failures, $checks;
    $checks++;

    if ($condition) {
        echo "  OK    $description" . ($detail === '' ? '' : "  ($detail)") . "\n";

        return;
    }

    echo "  FALLA $description" . ($detail === '' ? '' : "  ($detail)") . "\n";
    $failures[] = $description;
}

function municipalityId(PDO $pdo, string $slug): int
{
    $statement = $pdo->prepare('SELECT id FROM municipalities WHERE slug = ? LIMIT 1');
    $statement->execute([$slug]);
    $id = $statement->fetchColumn();

    if ($id === false) {
        fwrite(STDERR, "Falta el municipio '$slug' en la base de datos de pruebas.\n");
        exit(1);
    }

    return (int) $id;
}

function cleanUp(PDO $pdo): void
{
    $entityIds = $pdo->query("SELECT id FROM entities WHERE slug = '" . ENTITY_SLUG . "'")->fetchAll(PDO::FETCH_COLUMN);
    $facilityIds = $pdo->query("SELECT id FROM facilities WHERE slug = '" . FACILITY_SLUG . "'")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($entityIds as $id) {
        $pdo->prepare('DELETE FROM entity_contacts WHERE entity_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM entity_facilities WHERE entity_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM entities WHERE id = ?')->execute([$id]);
    }

    foreach ($facilityIds as $id) {
        $pdo->prepare('DELETE FROM entity_facilities WHERE facility_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM facilities WHERE id = ?')->execute([$id]);
    }
}

/**
 * @param list<array<string,mixed>> $results
 */
function hasEntity(array $results): bool
{
    foreach ($results as $row) {
        if (($row['slug'] ?? '') === ENTITY_SLUG) {
            return true;
        }
    }

    return false;
}

/**
 * @param list<array<string,mixed>> $results
 * @return array<string,mixed>|null
 */
function findEntity(array $results): ?array
{
    foreach ($results as $row) {
        if (($row['slug'] ?? '') === ENTITY_SLUG) {
            return $row;
        }
    }

    return null;
}

cleanUp($pdo);

$homeId = municipalityId($pdo, HOME_SLUG);
$trainingId = municipalityId($pdo, TRAINING_SLUG);

// Club con domicilio en La Laguna que entrena en La Matanza de Acentejo.
$pdo->prepare('INSERT INTO entities (name, slug, municipality_id, address, is_published) VALUES (?, ?, ?, ?, 1)')
    ->execute(['Club de prueba contactos', ENTITY_SLUG, $homeId, 'Camino de prueba, 10']);
$entityId = (int) $pdo->lastInsertId();

$pdo->prepare('INSERT INTO facilities (name, slug, municipality_id) VALUES (?, ?, ?)')
    ->execute(['Terrero de prueba', FACILITY_SLUG, $trainingId]);
$facilityId = (int) $pdo->lastInsertId();

$pdo->prepare('INSERT INTO entity_facilities (entity_id, facility_id, sort_order) VALUES (?, ?, 10)')
    ->execute([$entityId, $facilityId]);

$insertContact = $pdo->prepare(
    'INSERT INTO entity_contacts (entity_id, contact_type, label, person_name, role_title, phone, email, value, is_primary, sort_order)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$insertContact->execute([$entityId, 'phone', 'Teléfono1', null, null, ENTITY_PHONE, null, ENTITY_PHONE, 1, 10]);
$insertContact->execute([$entityId, 'email', 'Email1', null, null, null, ENTITY_EMAIL, ENTITY_EMAIL, 1, 30]);
$insertContact->execute([
    $entityId, 'person', 'Persona de contacto', 'Ricardo de Prueba', 'Presidente',
    PERSON_PHONE, PERSON_EMAIL, 'Ricardo de Prueba', 1, 50,
]);

$repo = new EntityRepository();

echo "=== 1. Ficha: los datos de la persona de contacto solo en su bloque ===\n";

$entity = $repo->findBySlug(ENTITY_SLUG);
check('Encuentra la entidad', $entity !== null);

$html = (string) View::render('entity-show', ['entity' => $entity, 'mapPoints' => []])->body;

// El bloque de datos generales va dentro de <dl class="contact-list">.
$start = strpos($html, '<dl class="contact-list">');
$end = $start === false ? false : strpos($html, '</dl>', $start);
check('La ficha pinta el bloque de datos de contacto', $start !== false && $end !== false);
$contactList = ($start !== false && $end !== false) ? substr($html, $start, $end - $start) : '';

check('El correo de la entidad sale en los datos generales', str_contains($contactList, ENTITY_EMAIL));
check('El teléfono de la entidad sale en los datos generales', str_contains($contactList, ENTITY_PHONE));
check('El correo de la persona de contacto NO sale en los datos generales', !str_contains($contactList, PERSON_EMAIL));
check('El teléfono de la persona de contacto NO sale en los datos generales', !str_contains($contactList, PERSON_PHONE));

check('El correo de la persona sigue saliendo en el bloque «Contacto»', str_contains($html, PERSON_EMAIL));
check('El teléfono de la persona sigue saliendo en el bloque «Contacto»', str_contains($html, PERSON_PHONE));
check('El nombre de la persona de contacto sigue saliendo', str_contains($html, 'Ricardo de Prueba'));

echo "\n=== 2. Filtro por municipio: domicilio o instalación ===\n";

$byHome = $repo->search(['municipio' => HOME_SLUG]);
check('Aparece al filtrar por el municipio del domicilio', hasEntity($byHome));

$byTraining = $repo->search(['municipio' => TRAINING_SLUG]);
check('Aparece al filtrar por el municipio donde entrena', hasEntity($byTraining));

$byOther = $repo->search(['municipio' => OTHER_SLUG]);
check('No aparece al filtrar por un tercer municipio', !hasEntity($byOther));

$matches = 0;
foreach ($byTraining as $row) {
    if (($row['slug'] ?? '') === ENTITY_SLUG) {
        $matches++;
    }
}
check('No se duplica en los resultados', $matches === 1, 'veces: ' . $matches);

$all = $repo->search([]);
check('Sin filtro de municipio sigue apareciendo', hasEntity($all));
check('Sin filtro de municipio no se pide el municipio de entrenamiento', !array_key_exists('training_municipality', $all[0] ?? []));

echo "\n=== 3. «Lugar de Práctica» en la tarjeta de resultados ===\n";

$rowByTraining = findEntity($byTraining);
check(
    'Al filtrar por la instalación, la consulta devuelve el municipio de entrenamiento',
    ($rowByTraining['training_municipality'] ?? null) === 'La Matanza de Acentejo',
    (string) ($rowByTraining['training_municipality'] ?? 'null')
);
check(
    'El municipio visible sigue siendo el del domicilio',
    ($rowByTraining['municipality'] ?? '') === 'San Cristóbal de La Laguna'
);

$render = static function (array $results, string $municipio): string {
    return (string) View::render('search-results', [
        'title' => 'Resultados',
        'filters' => ['q' => '', 'municipio' => $municipio, 'tipo' => '', 'modalidad' => ''],
        'results' => $results,
        'modalities' => [],
        'municipalities' => [],
        'entityTypes' => [],
        'mapPoints' => [],
        'dbError' => null,
    ])->body;
};

$htmlTraining = $render($byTraining, TRAINING_SLUG);
check('La tarjeta indica el lugar de práctica', str_contains($htmlTraining, 'Lugar de Práctica: La Matanza de Acentejo'));

$htmlHome = $render($byHome, HOME_SLUG);
check('Filtrando por el domicilio no se añade la línea', !str_contains($htmlHome, 'Lugar de Práctica:'));

$htmlAll = $render($all, '');
check('Sin filtro de municipio tampoco se añade la línea', !str_contains($htmlAll, 'Lugar de Práctica:'));

cleanUp($pdo);

echo "\n=== Resultado ===\n";
echo "Base de datos: $database\n";
echo "Comprobaciones: $checks\n";

if ($failures === []) {
    echo "Todas correctas.\n";
    exit(0);
}

echo 'Fallos: ' . count($failures) . "\n";
foreach ($failures as $failure) {
    echo "  - $failure\n";
}

exit(1);
