# AGENTS.md — ICEANOTES

## Checklist « mode dev app » — toujours vérifier

Au début de chaque session (et avant chaque release), vérifier que ces éléments existent et sont à jour :

1. **Version** — source unique : `config/app.json` (`app_version`), alignée sur la branche Git.
   Incréments **par dixièmes** : v0.7 → v0.71 → v0.72… (branches V0.71, V0.72…).
   Point unique de lecture : `APP_VERSION` (`config/database.php`).
2. **README.md** — à jour : structure, fonctionnalités récentes, conventions (`<?php // /chemin` en tête de fichier).
3. **docs/todo.md** — à jour : tâches, bug fixes, milestones. Check à chaque cycle cppDEP.
4. **Manifest PWA** — `manifest.php` (généré depuis `config/app.json`, chemins auto via `basePath()`),
   référencé par `includes/header.php` et `login.php`.
5. **.gitignore** — à jour (`*.sqlite*`, `database/dump/`, `.env`, secrets `_DEPLOY`, `_SANDBOX/arbo.txt`, IDE/OS).
6. **_SANDBOX/** — au minimum `arbo.bat`, `.htaccess` « deny all ».
7. **.htaccess** — racine (`Options -Indexes`, blocage fichiers cachés + `RedirectMatch 403` sur
   `database/`, `_SANDBOX/`, `install/_DEPLOY/`), `_SANDBOX/.htaccess` « deny all », `database/.htaccess` « deny all ».
8. **Audit sécurité** — `install/AUDIT_SECURITE.md` : re-vérifier après toute évolution sensible
   (auth, sessions, CSRF, SQL) et **re-dater à chaque version**.
9. **Doc chmod & déploiement** — `install/README.md` (droits fichiers/dossiers, URLs local/prod).
10. **Lien GitHub** — `config/app.json` → `github_url`, affiché en pied de page (`includes/footer.php`).
11. **URLs local / prod** — `config/urls.json` (`local`, `remote`, `public: "auto"`).
12. **Toujours check si site traduit** — frontend/backend traduits dans toutes les langues (`lang/fr.php`, `en.php`, `es.php`).

## Règles dures

- Ne **jamais** committer : `*.sqlite*`, `database/dump/`, `.env`, `install/_DEPLOY/config.json`, `deploy.log`.
- Ne **jamais** déployer par FTP : `database/`, `_SANDBOX/`, `install/_DEPLOY/` (exclusions `ftp_lib.php`).
- Configuration applicative éditée **uniquement** via `config/app.json` (source unique).
- Garder la convention d'en-tête de fichier : `<?php // /chemin/du/fichier.php`.
- Cycle release : **cppDEP** = commit → pull → push → deploy, avec incrément de version et check de `docs/todo.md`.
