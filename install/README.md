# install/

Scripts et fichiers d'installation / déploiement du projet ICEANOTES
(outils de déploiement FTP, audit sécurité, checklist projet).

## URLs de l'application (source : `config/urls.json`)

| Environnement | URL | Notes |
|---|---|---|
| Local (dev) | `http://127.0.0.1/ICEANOTES` | XAMPP sur le poste dev (Apache, htdocs) |
| Distant (prod) | `http://vinc.kinneri.com/ICEANOTES` | hébergement mutualisé (FTP 149.232.211.119:2521, racine `/ICEANOTES`) |

- `public: "auto"` : le manifest (`manifest.php`) et les chemins calculent l'URL à la volée
  (`basePath()` / `baseUrl()` dans `config/database.php`) — zéro chemin en dur,
  l'app marche à la racine ou dans n'importe quel sous-dossier.

## Environnement de référence (relevé le 2026-12-12)

| Élément | Valeur |
|---|---|
| Pile locale | XAMPP — Apache 2.4.58 (Win64), PHP **8.2.12** (min requis : PHP 8.0) |
| Base | SQLite via `pdo_sqlite` — fichier `database/iceanotes.sqlite` |
| Serveur distant | Apache/2.4.58, PHP 8.2.12, hébergement mutualisé |
| Extensions requises | `pdo_sqlite`, `mbstring`, `json`, `openssl`, `ftp` (déploiement) |

Notes :
- La version de l'application vient de `config/app.json` (`app_version`) ; ne la dupliquer nulle part.
- Les droits Unix (chmod) ci-dessous ne s'appliquent qu'à un serveur **Linux** : sous Windows
  (XAMPP ou serveur « Win64 »), ils sont non applicables.

## Droits fichiers / dossiers (chmod) — déploiement

Règle générale : **dossiers `755`, fichiers `644`**, propriétaire = l'utilisateur web.

```bash
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;

# Base SQLite : lecture/écriture par le serveur web uniquement
chown -R www-data:www-data database
chmod 770 database
chmod 660 database/iceanotes.sqlite
```

| Élément | Droits | Pourquoi |
|---|---|---|
| dossiers (`includes/`, `pages/`, `assets/`, …) | `755` | traversables, non listables (`Options -Indexes`) |
| fichiers PHP/JS/CSS/JSON | `644` | lecture seule pour le serveur |
| `database/` | `770` + `.htaccess deny all` + `RedirectMatch 403` racine | inaccessible au navigateur |
| `database/iceanotes.sqlite` | `660` | écrivable par le serveur, invisible du web |
| `_SANDBOX/`, `install/_DEPLOY/` | interdits au web (`.htaccess` + racine) | outils de dev / secrets |

## À vérifier après chaque déploiement

1. `http(s)://<host>/ICEANOTES/database/iceanotes.sqlite` → **403** (et `_SANDBOX/arbo.bat` → **403**).
2. `http(s)://<host>/ICEANOTES/login.php` → **200**, version en pied de page = `app_version` de `config/app.json`.
3. `manifest.php` servi en `application/manifest+json` avec les bons chemins.

## Déploiement FTP (code uniquement)

Jamais `database/`, `_SANDBOX/`, `install/_DEPLOY/` (exclusions dans `install/_DEPLOY/ftp_lib.php`) :

```bash
# Depuis la racine du projet
php install/_DEPLOY/ftp.php            # transfère les fichiers modifiés
php install/_DEPLOY/ftp.php --dry-run  # simulation
php install/_DEPLOY/ftp.php --list     # liste des fichiers pris en compte
```

Identifiants : `install/_DEPLOY/config.json` (non versionné, voir `config.example.json`).
Panel web : `install/_DEPLOY/panel.php` (localhost uniquement). Journal : `deploy.log`.

## Checklist de projet

Voir **`install/AGENTS.md`** : version, README, `docs/todo.md`, manifest, `.gitignore`,
`.htaccess`, audit sécurité (`AUDIT_SECURITE.md`), droits, GitHub, URLs.
