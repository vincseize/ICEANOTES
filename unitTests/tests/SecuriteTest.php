<?php // /unitTests/tests/SecuriteTest.php
// Audit statique automatisé (lecture seule) : XSS brut, SQL dynamique, exécution de code,
// fichiers sensibles protégés. Périmètre : le code applicatif (hors _SANDBOX, unitTests,
// install/_DEPLOY qui sont eux-mêmes « deny all »).

use PHPUnit\Framework\TestCase;

final class SecuriteTest extends TestCase
{
    /** @return string[] chemins relatifs des fichiers PHP du périmètre applicatif */
    private function fichiersApp(): array
    {
        $root = BASE_PATH;
        $exclude = ['/_SANDBOX/', '/unitTests/', '/install/_DEPLOY/', '/.git/'];
        $iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        $files = [];
        foreach ($iter as $file) {
            if ($file->getExtension() !== 'php') continue;
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root)));
            foreach ($exclude as $ex) {
                if (str_contains($rel, $ex)) continue 2;
            }
            $files[] = $rel;
        }
        $this->assertNotEmpty($files);
        return $files;
    }

    public function testAucuneSortieBruteDeSuperglobale(): void
    {
        foreach ($this->fichiersApp() as $rel) {
            $src = file_get_contents(BASE_PATH . $rel);
            $this->assertDoesNotMatchRegularExpression(
                '/(?:echo|print|<\\?=)\s*\$_(GET|POST|REQUEST|COOKIE|SERVER)\b/',
                $src,
                "Sortie brute de superglobale dans $rel"
            );
        }
    }

    public function testPasDeSqlDynamiqueHorsSandbox(): void
    {
        foreach ($this->fichiersApp() as $rel) {
            $src = file_get_contents(BASE_PATH . $rel);
            // ->query("...") ou ->exec("...") avec interpolation de variable = SQL dynamique
            $this->assertDoesNotMatchRegularExpression(
                '/->(query|exec)\(\s*"[^"]*\$/' ,
                $src,
                "SQL dynamique (variable interpolée) dans $rel"
            );
            $this->assertDoesNotMatchRegularExpression(
                "/->(query|exec)\(\s*'[^']*\\\$/",
                $src,
                "SQL dynamique (variable interpolée) dans $rel"
            );
        }
    }

    public function testPasDeFonctionDExecutionDeCode(): void
    {
        foreach ($this->fichiersApp() as $rel) {
            $src = file_get_contents(BASE_PATH . $rel);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(eval|shell_exec|passthru|system|popen|proc_open)\s*\(/',
                $src,
                "Fonction d'exécution de code dans $rel"
            );
        }
    }

    public function testPasDIncludeDeVariable(): void
    {
        foreach ($this->fichiersApp() as $rel) {
            $src = file_get_contents(BASE_PATH . $rel);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(include|require)(_once)?\s*\(?\s*\$_(GET|POST|REQUEST|COOKIE)/',
                $src,
                "Include/require de superglobale dans $rel"
            );
        }
    }

    public function testDossiersSensiblesInterditsAuWeb(): void
    {
        foreach (['database/.htaccess', '_SANDBOX/.htaccess', 'unitTests/.htaccess', 'install/_DEPLOY/.htaccess', '.htaccess'] as $f) {
            $this->assertFileExists(BASE_PATH . '/' . $f, "Protection manquante : $f");
        }
        foreach (['database/.htaccess', '_SANDBOX/.htaccess', 'unitTests/.htaccess'] as $f) {
            $this->assertStringContainsString('denied', file_get_contents(BASE_PATH . '/' . $f), "$f doit contenir un refus d'accès");
        }
        $racine = file_get_contents(BASE_PATH . '/.htaccess');
        foreach (['database/', '_SANDBOX/', 'install/_DEPLOY/'] as $d) {
            $this->assertStringContainsString($d, $racine, ".htaccess racine doit bloquer $d");
        }
    }

    public function testGitignoreCouvreSecretsEtBases(): void
    {
        $gi = file_get_contents(BASE_PATH . '/.gitignore');
        foreach (['*.sqlite*', 'database/dump/', 'install/_DEPLOY/config.json', '.env', '_SANDBOX/arbo.txt', '.phpunit.cache'] as $pattern) {
            $this->assertStringContainsString($pattern, $gi, ".gitignore doit contenir : $pattern");
        }
    }
}
