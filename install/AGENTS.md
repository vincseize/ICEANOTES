# AGENTS.md — ITINARY-R

## Checklist « mode dev app » — toujours vérifier

Au début de chaque session (et avant chaque release), vérifier que ces éléments existent et sont à jour :

1. **Version** — source unique : `config/app.json` (`app_version`), alignée sur la branche Git dans le nom
   (aucune autre clé de version dans le code : le point unique de lecture est `$config['app_version']`).
2. **README.md** — à jour : structure, fonctionnalités récentes, conventions (`<?php // /chemin` en tête de fichier).
3. **docs/todo.md** — à jour : structure, bug fixes, milestones.
4. **Manifest PWA** — `manifest.php` (généré depuis `config/app.json`), référencé par
   `includes/header.php` avec les icônes `assets/icon.svg` / `assets/icon-maskable.svg`.
5. **.gitignore** — à jour (base SQLite, `.env`, `storage/clients/`, `storage/tiles/`, `_SANDBOX/arbo.txt`, IDE/OS).
6. **_SANDBOX/** — au minimum `arbo.bat` (cf. les scripts existants du dossier), `.htaccess` interdisant l'accès web.
7. **.htaccess** — racine (`Options -Indexes`, blocage des fichiers cachés, `DirectoryIndex`),
   `_SANDBOX/.htaccess` « deny all », `db/.htaccess` « deny all ».
8. **Audit sécurité** — `AUDIT_SECURITE.md` : à re-vérifier après toute évolution sensible
   (auth, sessions, uploads, CSRF) et à re-dater à chaque version ; sinon le signaler comme périmé.
9. **Doc chmod & déploiement** — `install/README.md` (droits fichiers/dossiers, URLs local/prod).
10. **Lien GitHub** — `config/app.json` → `github_url`, affiché en pied de page (`includes/footer.php`).
11. **URLs local / prod** — `config/urls.json` (`local`, `remote`, `public: auto`), utilisées pour les
    QR codes et le manifest.
12. **Toujours check si site traduit**, frontend backend traduit ds ttes les langues /lang .json

## Règles dures

- Ne **jamais** committer : `*.sqlite*`, `.env`, contenu `storage/clients/`.
- Configuration applicative editée **uniquement** via `config/app.json` (source unique).
- Garder la convention d'en-tête de fichier : `<?php // /chemin/du/fichier.php`.
