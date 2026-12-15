<?php // /unitTests/tests/bootstrap.php
// Bootstrap PHPUnit : charge l'application ICEANOTES (config, helpers e()/t(), getDB())
// une seule fois pour toute la suite de tests. En CLI, aucun en-tête HTTP n'est envoyé.
//
// BASE DE TEST : la vraie base database/iceanotes.sqlite n'est JAMAIS modifiée.
// testPdo() en fait une COPIE dans le dossier temporaire du système et renvoie un PDO
// dessus ; la copie est supprimée à la fin du processus. Les tests d'écriture éventuels
// passent exclusivement par testPdo().

$ROOT = dirname(__DIR__, 2);

if (!defined('ICEANOTES_TESTS')) {
    define('ICEANOTES_TESTS', true);
}

require_once $ROOT . '/config/database.php';

/** PDO sur une COPIE temporaire de la base réelle — la vraie base n'est jamais touchée. */
function testPdo(): PDO
{
    static $pdo = null;
    static $copy = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $real = DB_PATH;
    $copy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'iceanotes-tests-' . getmypid() . '.sqlite';
    if (is_file($real) && !copy($real, $copy)) {
        fwrite(STDERR, "Impossible de copier la base de test vers $copy\n");
        exit(1);
    }
    $pdo = new PDO('sqlite:' . $copy);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    register_shutdown_function(static function () use (&$copy): void {
        foreach (['', '-journal', '-wal', '-shm'] as $suffix) {
            if (is_file($copy . $suffix)) {
                @unlink($copy . $suffix);
            }
        }
    });

    return $pdo;
}
