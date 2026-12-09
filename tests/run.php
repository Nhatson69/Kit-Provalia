<?php
// Mini-lanceur de tests, sans dépendance : php tests/run.php
// Chaque fonction dont le nom commence par test_ dans un fichier tests/*Test.php est exécutée.

require __DIR__ . '/../autoload.php';
require __DIR__ . '/bootstrap.php';

final class EchecAssertion extends Exception
{
}

function egal(mixed $attendu, mixed $obtenu, string $message = ''): void
{
    if ($attendu !== $obtenu) {
        throw new EchecAssertion(trim($message . ' — attendu : ' . var_export($attendu, true)
            . ', obtenu : ' . var_export($obtenu, true)));
    }
}

function vrai(bool $condition, string $message = 'condition fausse'): void
{
    if (!$condition) {
        throw new EchecAssertion($message);
    }
}

function leve(string $classeException, callable $action): void
{
    try {
        $action();
    } catch (Throwable $e) {
        if ($e instanceof $classeException) {
            return;
        }
        throw new EchecAssertion("exception $classeException attendue, " . get_class($e) . ' levée : ' . $e->getMessage());
    }
    throw new EchecAssertion("exception $classeException attendue, aucune levée");
}

foreach (glob(__DIR__ . '/*Test.php') as $fichier) {
    require $fichier;
}

$tests = array_filter(get_defined_functions()['user'], fn($f) => str_starts_with($f, 'test_'));
sort($tests);
$echecs = 0;
foreach ($tests as $test) {
    try {
        $test();
        echo "  OK    $test\n";
    } catch (Throwable $e) {
        $echecs++;
        echo "  ECHEC $test\n        " . $e->getMessage() . "\n";
    }
}
echo "\n" . count($tests) . ' tests, ' . $echecs . " échec(s)\n";
exit($echecs === 0 ? 0 : 1);
