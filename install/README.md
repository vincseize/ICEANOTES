# install/

Scripts et fichiers d'installation / déploiement du projet
(dépendances, config serveur, SQL initial, etc.).

## URLs de l'application (source : `config/urls.json`)

| Environnement | URL | Notes |
|---|---|---|
| Local (dev) | `https://127.0.0.1/ITINARY-R` | XAMPP sur le poste dev (Apache, htdocs) |
| Distant (prod) | `http://vinc.kinneri.com/ITINARY-R` | hébergement mutualisé, sous-dossier `/ITINARY-R` |

- `public: "auto"` : les QR codes et le manifest calcule l'URL publique
  (local en dev, remote en prod) — rien à modifier entre les deux environnements.
- En prod, le sous-dossier est calculé par `config/config.php` (comparaison
  `DOCUMENT_ROOT` ↔ racine filesystem, fallback sur l'URI) : zéro chemin en dur.

## Environnement de référence (relevé le 2026-11-27)

Source : admin → Gestion du site → « Configuration du serveur » (bouton Copier / .txt).

| Élément | Valeur |
|---|---|
| Pile locale | XAMPP — Apache 2.4.58 (Win64), OpenSSL 3.1.3 |
| PHP | **8.2.12** (apache2handler, 64 bits) — minimum requis : PHP 8.0 |
| SQLite | **3.39.2** via `pdo_sqlite` (fichier `db/itinary.sqlite`) |
| Serveur distant | Apache/2.4.58 (Win64), OpenSSL/3.1.3, PHP/8.2.12 (signature des pages d'erreur) |
| Limites PHP (local) | `memory_limit` 512M · `upload_max_filesize` 40M · `post_max_size` 40M · `max_execution_time` 120 · `max_file_uploads` 20 |
| Fuseau | Europe/Berlin |
| Extensions requises | `pdo_sqlite`, `mbstring`, `gd`, `fileinfo`, `exif`, `curl`, `zip`, `intl`, `openssl`, `json`, `ftp` (déploiement) |
| Extensions facultatives | `imagick` (conversion HEIC côté serveur), `opcache`, `sqlite3` |

Notes :
- La version de l'application vient de `config/app.json` (`app_version`) ; ne la dupliquer nulle part.
- Les droits Unix (chmod) de la section suivante ne s'appliquent qu'à un serveur **Linux** : sous Windows
  (XAMPP, ou serveur annonçant « Win64 »), PHP ne connaît pas les vrais droits et le panel « Gestion du site » les affiche « non applicables ».
- Après un changement de serveur ou de version PHP, refaire le relevé et mettre ce tableau à jour.

## Droits fichiers / dossiers (chmod) — déploiement

Règle générale : **dossiers `755`, fichiers `644`**, propriétaire = l'utilisateur web.

```bash
# Depuis la racine du projet déployé
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;

# Dossiers modifiables par le serveur web (collection clients)
chown -R www-data:www-data storage/clients db
chmod 770 storage/clients db

# Cache de tuiles OSM (carte en local) : doit rester accessible au serveur web
mkdir -p storage/tiles
chown -R www-data:www-data storage/tiles
chmod 775 storage/tiles

# Base SQLite : lecture/écriture par le serveur uniquement
chmod 660 db/itinary.sqlite
```

| Élément | Droits | Pourquoi |
|---|---|---|
| dossiers (`includes/`, `js/`, `css/`, `assets/`, …) | `755` | traversables par le serveur, non listables (`Options -Indexes`) |
| fichiers PHP/JS/CSS/JSON | `644` | lecture seule pour le serveur, aucun exécutable |
| `config/` et `config/*.json` | `755` / `644` | secrets hors `.env` ; jamais exécutables |
| `db/` | `770` + `.htaccess deny all` | accessible au serveur web, inaccessible au navigateur |
| `db/itinary.sqlite` | `660` | écrit par le serveur, invisible du web |
| `storage/clients/` | `770` + `.htaccess` | uploads clients : écrits par le serveur uniquement |
| `storage/tiles/` | `775` + dossier du cache tuiles | écrit par le serveur (téléchargement/admin), servi par `api/tile.php` |
| `_SANDBOX/` | `750` + `.htaccess deny all` | outils CLI de dev, jamais servis |

À vérifier après chaque déploiement :

1. `https://<host>/ITINARY-R/db/itinary.sqlite` et `/_SANDBOX/arbo.bat` → **403**.
2. La version affichée en pied de page correspond à `config/app.json`.
3. Les QR codes pointent vers l'URL `remote`.
4. **Tuiles OSM** : précharger le cache serveur une fois par déploiement —
   `php _SANDBOX/tiles_warm.php` (CLI, ~5 000 tuiles Martinique z8–15, ~50–100 Mo),
   ou via le panel admin « Cartes locales » (téléchargement par lots).
5. **Icône PWA** : le manifest doit déclarer les **PNG 192/512** (`assets/icon-*.png`,
   `assets/icon-maskable-*.png`) — les launchers Android (Chrome, Opera « Ajouter à
   l'écran d'accueil ») ignorent les SVG et tomberaient sur une icône générique.
   Test : « Ajouter à la page d'accueil » sur mobile → l'icône bleue 1-2-3 apparaît.

### Droits (chmod) sans accès SSH

Trois moyens, du plus direct au dernier recours :

1. **Panel admin « Gestion du site »** (`admin_9720045/site.php`) : affiche les droits
   réels vs attendus, bouton **« Appliquer les droits cibles »** (exécute le chmod
   récursif via PHP), et vérifications sécurité automatiques. Marche si les fichiers
   appartiennent au même utilisateur que le serveur web.
2. **SSH / terminal** (le plus fiable) :
   ```bash
   find /chemin/ITINARY-R -type d -exec chmod 755 {} \;
   find /chemin/ITINARY-R -type f -exec chmod 644 {} \;
   chmod 770 /chemin/ITINARY-R/storage/clients /chemin/ITINARY-R/db
   chmod 775 /chemin/ITINARY-R/storage/tiles
   chmod 660 /chemin/ITINARY-R/db/itinary.sqlite
   ```
3. **Outil temporaire** : depuis le panel admin, bouton « Créer l'outil chmod »
   (copie `install/chmod_fix.php` depuis `_SANDBOX/chmod_fix.tpl.php`), puis dans le
   navigateur : 1ʳᵉ visite → clé ; `?token=<CLE>` → exécution ; `?action=delete&token=<CLE>`
   → suppression. Le fichier n'existe sur le serveur **que pendant l'opération**.

Ne jamais laisser `install/chmod_fix.php` sur un serveur de production.

## LibreTranslate (traduction auto des médias) — LOCAL UNIQUEMENT

La traduction automatique (`includes/translate.php`, `config/translate.json`)
utilise un serveur **LibreTranslate auto-hébergé sur le poste de dev** :
`http://127.0.0.1:5000`. Il n'existe PAS sur le serveur distant — la config est
d'ailleurs exclue du déploiement FTP (`install/_DEPLOY/ftp_lib.php`,
pattern `^translate\.json$`) et le fichier distant reste sur `enabled: false`.

**Lancer le serveur** (après un redémarrage de la machine, sinon « Erreur de
traduction » côté app) :

```
C:\Python312\Scripts\libretranslate.exe --host 127.0.0.1 --port 5000
```

- Modèles installés (via `argospm list`) : fr↔en↔es↔nl ; le pivot fr→nl passe
  par en automatiquement.
- Vérifier : `curl http://127.0.0.1:5000/languages` (doit lister fr, en, es, nl).
- Réglage app : `config/translate.json` (`enabled`, `url`, `timeout_s`) ou
  panel admin > Medias > « Traduction automatique ».
- Générer/compléter une langue : `_SANDBOX/temp/gen_langs.php` (CLI, resumable,
  cache dans `_SANDBOX/temp/`).

## Checklist de projet

Voir **`install/AGENTS.md`** : version, README, manifest, `.gitignore`,
`_SANDBOX/arbo.bat`, `.htaccess`, audit sécurité, droits, GitHub, URLs.

## Après un transfert FTP (FileZilla)

**Non, pas besoin de re-appliquer les chmod à chaque déploiement.**

- Les fichiers code (`.php`, `.css`, `.js`, `.json`, images…) arrivent en FTP avec
  les droits par défaut du serveur (typiquement `644` fichiers / `755` dossiers)
  = exactement les droits cibles. **Rien à faire.**
- Le panel « Gestion du site » n'est alors qu'une **vérification** (lecture seule) :
  un coup d'œil suffit ; ne cliquer « Appliquer les droits cibles » que s'il
  signale des écarts.

**Quand re-appliquer les chmod** (ou vérifier de près) :

- après avoir (ré)créé ou **écrasé par** transfert : `db/itinary.sqlite` (cible `660`),
  `db/` (`770`), `storage/clients/` (`770`), `storage/tiles/` (`775`) — un fichier
  *nouvellement uploadé* par FTP n'hérite pas des droits spéciaux du dossier ;
- après suppression/recréation d'un de ces dossiers ;
- si le panel signale un écart ou si `db/…sqlite` / `_SANDBOX/…` répond autre chose que **403**.

**Astuce déploy** : ne transférer par FTP que le code (`.php/.css/.js/.json`,
`assets/`), jamais `db/` ni `storage/` — ainsi les droits spéciaux posés une fois
sur le serveur restent en place durablement. Le faire automatiquement :
`install/_DEPLOY/ftp.php`, ou via le panel web `install/_DEPLOY/panel.php`
(raccourci dans le panel admin « Gestion du site » — voir `install/_DEPLOY/README.md`).
