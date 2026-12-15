# /unitTests — tests unitaires PHPUnit (ICEANOTES)

PHPUnit 11 en phar autonome (pas de Composer) : `phpunit.phar` (à la racine de ce dossier).

## Lancer les tests (à la racine du projet)

```bat
php unitTests\phpunit.phar -c unitTests\phpunit.xml
```

Option lisible : `php unitTests\phpunit.phar -c unitTests\phpunit.xml --testdox`

## Structure

- `phpunit.xml` — config PHPUnit (bootstrap + suite `tests/`)
- `tests/bootstrap.php` — charge `config/database.php` de l'app (config, helpers `e()`/`t()`, constantes)
  et fournit `testPdo()` : un PDO sur une **copie temporaire** de `database/iceanotes.sqlite`
  (supprimée à la fin). La vraie base n'est jamais modifiée.
- `tests/` — les tests (`*Test.php`) :
  - `AppTest` — config (`app.json` → `APP_VERSION`, format `vX.Y`), échappement `e()`, hash de mot de passe
  - `TraductionsTest` — parité des clés fr/en/es, valeurs non vides, `t()` (traduction, fallback, interpolation)
  - `BaseTest` — schéma SQLite (tables, seed users_types/ICEA, clés étrangères, `token_hash` en sha256)
  - `SecuriteTest` — audit statique : pas de sortie brute de superglobale, pas de SQL dynamique,
    pas d'exécution de code, `.htaccess` « deny all » en place, `.gitignore` à jour

## Notes

- En CLI, `config/database.php` n'envoie pas d'en-tête HTTP.
- Exclu du déploiement FTP (`unittests` dans `DEPLOY_EXCLUDE_DIRS`, `install/_DEPLOY/ftp_lib.php`) ;
  interdit au web par `unitTests/.htaccess` ; après un déploiement, `unitTests/phpunit.xml` doit répondre 403.
- `unitTests/.phpunit.cache/` est dans le `.gitignore`.
- VS Code peut souligner `TestCase` / `assert…` en rouge : l'extension PHP ne lit pas l'intérieur du
  phar. Sans conséquence sur les tests.
