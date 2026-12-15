# TODO — ICEANOTES

Suivi des tâches, bug fixes et milestones. Check à chaque cycle cppDEP (commit → pull → push → deploy),
avec incrément de version dans `config/app.json` (`app_version`).

**Règle de versionning : incréments par dixièmes** — v0.7 → v0.71 → v0.72 → … (pas de v0.8 directement).
Branche Git alignée : V0.71, V0.72, …

## Version en cours : v0.74 (branche V0.74) — prochaine : v0.75

## À faire

- [ ] Recommandations audit : HSTS/HTTPS en prod, rate limiting IP, tokens CSRF par formulaire
- [ ] Vérifier traductions fr/en/es complètes après chaque évolution de l'interface

## Eventuellement (backlog)

- [ ] `pages/ecoles.php` : bloc AJAX « reorder » mort — `UPDATE ecoles SET ??? = ?` (SQL invalide, jamais déclenché car pas de colonne `ordre` sur ecoles) → supprimer le bloc, ou ajouter une vraie colonne `ordre`
- [ ] `pages/ecoles.php` : `t('ok_' . $_GET['ok'])` construit une clé de traduction depuis le GET → whitelister les valeurs (`add|edit|toggle|delete`)
- [ ] `pages/ecoles.php` : emojis ✅ / ❌ / ✕ dans l'UI — même problème que les drapeaux (v0.72) : ne rendent pas sur Windows → remplacer par des icônes SVG/textes
- [ ] Chemins en dur `/ICEANOTES/...` dans les pages (`redirect()`, `actionButtons()`, `resetLink()` dans `config/database.php`) → utiliser `basePath()` partout (règle « zéro chemin en dur » de v0.71)

## Fait en v0.74

- [x] Nettoyage de toutes les références ITINARY-R : outils `compte_import.php` / `compte_sync.php` / `sync_lib.php` supprimés (comparaison de contenu réintégrée dans `ftp_lib.php`), `manifest_*.json` + `tmp/` supprimés, vérif post-deploy FTP → `database/iceanotes.sqlite`, `panel.php` réparé (`config/database.php` au lieu de `bootstrap.php`, onglet `admin_tabs` supprimé, `remote_root` → `/ICEANOTES`), `ftp.php` / `config.example.json` / README `_DEPLOY` mis à jour

## Fait en v0.73

- [x] `unitTests/` adapté à ICEANOTES (harnais copié d'ITINARY-R auparavant) : `tests/bootstrap.php` charge `config/database.php` + `testPdo()` (PDO sur copie temporaire de la base, jamais la vraie), tests `AppTest` / `TraductionsTest` / `BaseTest` / `SecuriteTest` (audit statique automatisé), suppressions des tests ITINARY-R (Geo/Mcp/RouteDescription/Themes), `phpunit.xml` + README réécrits — **21 tests, 583 assertions, OK**
- [x] `unitTests` exclu du déploiement FTP (`DEPLOY_EXCLUDE_DIRS` dans `install/_DEPLOY/ftp_lib.php`) + `unitTests/.phpunit.cache/` ajouté au `.gitignore`
- [x] Check sécurité 2026-12-15 : scan statique OK (aucune sortie brute de superglobale, SQL 100 % statique hors `_SANDBOX`, pas d'exécution de code, `.htaccess` « deny all » en place), audit re-daté v0.73
- [x] `_SANDBOX/arbo.txt` régénéré (arbo.bat en CLI bloque sur le garde-fou login — régénéré via le même moteur `arbo.php`)

## Fait en v0.72

- [x] Sélecteur de langue : vrais drapeaux SVG locaux (`assets/icons/flags/fr|gb|es.svg`) dans `includes/header.php` et `login.php` (les emojis 🇫🇷 ne rendent pas sur Windows)
- [x] Traductions : 3 clés manquantes ajoutées en fr/en/es (`cannot_deactivate_admin`, `cannot_delete_admin`, `cannot_delete_superviseur`) ; check complet 131 clés × 3 langues, 0 manquante

## Fait en v0.71

- [x] `config/urls.json` : URLs local/prod centralisées (`public: "auto"`)
- [x] `manifest.php` généré depuis `config/app.json` + `basePath()` (zéro chemin en dur) ; `manifest.json` supprimé
- [x] `includes/footer.php` : version (`APP_VERSION`) + lien GitHub (`github_url`)
- [x] `install/README.md` + `install/AGENTS.md` : réécrits pour ICEANOTES (plus de références ITINARY-R)

## Fait récemment

- 2026-12-12 — audit sécurité v0.6 (voir `install/AUDIT_SECURITE.md`) : `session_regenerate_id` au login + remember-me, throttle 5/15min sur le login, flag `Secure` cookies en HTTPS
- v0.6 : hygiène pré-cppDEP — `.gitignore` (sqlite, secrets `_DEPLOY`), `.htaccess` racine + `database/` + `_SANDBOX/` « deny all », clé `app_version` dans `config/app.json`
- v0.6 : traductions vérifiées (dernier commit « Tradutions verif check »)
