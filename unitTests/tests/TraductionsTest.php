<?php // /unitTests/tests/TraductionsTest.php
// Cohérence des traductions fr/en/es : mêmes clés partout, valeurs non vides.

use PHPUnit\Framework\TestCase;

final class TraductionsTest extends TestCase
{
    private const LANGUES = ['fr', 'en', 'es'];

    /** @return array<string, array<string, string>> */
    private function chargerLangues(): array
    {
        $dicts = [];
        foreach (self::LANGUES as $lang) {
            $file = BASE_PATH . '/lang/' . $lang . '.php';
            $this->assertFileExists($file, "Fichier de langue manquant : $file");
            $dicts[$lang] = require $file;
            $this->assertIsArray($dicts[$lang]);
        }
        return $dicts;
    }

    public function testToutesLesLanguesOntLesMemesCles(): void
    {
        $dicts = $this->chargerLangues();
        $ref = array_keys($dicts['fr']);
        sort($ref);
        foreach (self::LANGUES as $lang) {
            $cles = array_keys($dicts[$lang]);
            sort($cles);
            $this->assertSame($ref, $cles, "Clés différentes entre fr et $lang");
        }
    }

    public function testAucuneValeurVide(): void
    {
        foreach ($this->chargerLangues() as $lang => $dict) {
            foreach ($dict as $cle => $valeur) {
                $this->assertNotSame('', trim((string) $valeur), "Traduction vide : $lang.$cle");
            }
        }
    }

    public function testHelperTRetourneLaTraduction(): void
    {
        $dict = require BASE_PATH . '/lang/fr.php';
        $cle = array_key_first($dict);
        $this->assertSame($dict[$cle], t($cle));
    }

    public function testHelperTFallbackSurCleInconnue(): void
    {
        $this->assertSame('cle_inexistante_xyz', t('cle_inexistante_xyz'));
    }

    public function testHelperTInterpoleLesVariables(): void
    {
        $this->assertSame('42 note(s)', t('notes_total', ['n' => 42]));
    }
}
