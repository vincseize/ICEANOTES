<?php // /unitTests/tests/BaseTest.php
// Tests de la base SQLite via une COPIE temporaire (voir testPdo() dans bootstrap.php).

use PHPUnit\Framework\TestCase;

final class BaseTest extends TestCase
{
    public function testTablesRequisesExistent(): void
    {
        $pdo = testPdo();
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        foreach (['users', 'users_types', 'ecoles', 'filieres', 'promotions', 'modules', 'etudiants', 'note_types', 'notes', 'remember_tokens'] as $table) {
            $this->assertContains($table, $tables, "Table manquante : $table");
        }
    }

    public function testTypesUtilisateursSeed(): void
    {
        $pdo = testPdo();
        $labels = $pdo->query('SELECT label FROM users_types')->fetchAll(PDO::FETCH_COLUMN);
        foreach (['admin', 'superviseur', 'user', 'guest'] as $label) {
            $this->assertContains($label, $labels);
        }
    }

    public function testEcoleIceaSeed(): void
    {
        $pdo = testPdo();
        $nom = $pdo->query("SELECT nom FROM ecoles WHERE nom = 'ICEA'")->fetchColumn();
        $this->assertSame('ICEA', $nom);
    }

    public function testClesEtrangeresActives(): void
    {
        $pdo = testPdo();
        $this->assertSame(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn());
    }

    public function testRememberTokenStockeHash(): void
    {
        // La colonne token_hash doit exister et ne jamais contenir de token en clair (sha256 = 64 hex)
        $pdo = testPdo();
        $cols = array_column($pdo->query('PRAGMA table_info(remember_tokens)')->fetchAll(), 'name');
        $this->assertContains('token_hash', $cols);
        $hash = $pdo->query('SELECT token_hash FROM remember_tokens LIMIT 1')->fetchColumn();
        if ($hash !== false) {
            $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $hash);
        }
        $this->assertTrue(true); // table vide acceptée : pas de token = rien à vérifier
    }
}
