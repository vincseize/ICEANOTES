<?php // /unitTests/tests/AppTest.php
// Tests de base de l'application : config, version, helpers.

use PHPUnit\Framework\TestCase;

final class AppTest extends TestCase
{
    public function testHelperEscapesHtml(): void
    {
        $this->assertSame('&lt;b&gt;', e('<b>'));
        $this->assertSame('&quot;x&quot;', e('"x"'));
        $this->assertSame('', e(null));
    }

    public function testAppJsonHasRequiredKeys(): void
    {
        $json = json_decode(file_get_contents(BASE_PATH . '/config/app.json'), true);
        $this->assertIsArray($json);
        foreach (['name', 'app_version', 'year_start', 'github_url'] as $key) {
            $this->assertArrayHasKey($key, $json, "Clé manquante dans config/app.json : $key");
            $this->assertNotEmpty($json[$key], "Clé vide dans config/app.json : $key");
        }
    }

    public function testAppVersionMatchesConfigAndFormat(): void
    {
        $json = json_decode(file_get_contents(BASE_PATH . '/config/app.json'), true);
        $this->assertSame($json['app_version'], APP_VERSION, 'APP_VERSION doit lire config/app.json');
        $this->assertMatchesRegularExpression('/^v\d+\.\d+$/', APP_VERSION, 'Format de version : vX.Y (dixièmes)');
    }

    public function testPasswordHashRoundtrip(): void
    {
        $hash = hashPassword('mot-de-passe-test');
        $this->assertTrue(verifyPassword('mot-de-passe-test', $hash));
        $this->assertFalse(verifyPassword('mauvais', $hash));
    }

    public function testBasePathReturnsStringWithoutTrailingSlash(): void
    {
        $bp = basePath();
        $this->assertSame($bp, rtrim($bp, '/'));
    }
}
