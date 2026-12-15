# install/_DEPLOY/ — déploiement FTP

Déploiement du **code uniquement** (jamais `database/`, ni `_SANDBOX/`, ni `_DEPLOY/`),
en remplacement du transfert manuel FileZilla. Deux façons :

| | CLI `ftp.php` | Panel web `panel.php` |
|---|---|---|
| Quoi | transfert des fichiers modifiés | idem, bouton « Déployer » |
| Où | terminal, depuis la racine | **localhost uniquement** (verrou IP + `.htaccess`) |
| Identifiants | `config.json` (obligatoire) | formulaire (session) + « Se souvenir de moi » → `config.json` |
| URL | — | `http://127.0.0.1/ICEANOTES/install/_DEPLOY/panel.php` |

## Installation (une fois)

```bash
cd install/_DEPLOY
cp config.example.json config.json
```

Puis éditer `config.json` (identifiants FileZilla : hôte, identifiant, mot de passe) —
nécessaire pour le CLI ; le panel peut fonctionner sans (saisie dans le formulaire,
session du navigateur, ou « Se souvenir de moi » qui crée `config.json`).

**`config.json` n'est JAMAIS versionné** (`.gitignore`) ni servi en web
(`.htaccess` : tout fichier à extension est interdit, sauf `panel.php`, lui-même
réservé à 127.0.0.1/::1 avec un second verrou en PHP). Journal : `deploy.log` (gitignore).
Un ancien `config.php` (legacy) est encore lu en secours, mais le format de référence est le JSON.

## Vérification réseau (port FTP)

Le panel affiche en permanence une **info réseau** : le port FTP de `config.json`
est-il joignable depuis le réseau actuel ? (lien « Re-vérifier » pour retester.)
Un **réseau de box, un pare-feu ou un partage de connexion mobile** bloquent en
effet parfois les ports FTP sortants — si l'info est rouge, changer de réseau
(Wi-Fi différent ou données mobiles directes). Le CLI `ftp.php` logue le même
test avant chaque connexion (`deploy.log`).

**Progression en live** : pendant le déploiement lancé depuis le panel, chaque ligne
(fichier, taille, chmod, suppression) apparaît **au fil de l'eau** dans la page
(journal défilant + auto-scroll), comme un terminal — plus d'attente aveugle.

## Utilisation (CLI, depuis la racine du projet)

```bash
php install/_DEPLOY/ftp.php              # transfère les fichiers nouveaux/modifiés
php install/_DEPLOY/ftp.php --list       # quels fichiers code sont pris en compte (sans connexion)
php install/_DEPLOY/ftp.php --dry-run    # simulation : liste le programme de transfert
php install/_DEPLOY/ftp.php --force      # re-transfère tout (comparaison de taille ignorée)
php install/_DEPLOY/ftp.php --prune      # + suppression serveur des fichiers code disparus en local
```

Prérequis : PHP CLI avec `ext-ftp` (activé par défaut sur XAMPP).
FTPS utilisé si disponible (`ssl => true` dans la config).

## Ce que le script fait (et ne fait pas)

| Étape | Détail |
|---|---|
| 1. Parcours local | tous les fichiers sauf `database/`, `_SANDBOX/`, `_DEPLOY/`, `unitTests/`, `.git/`, `.vibe/`, IDE/OS, `*.log`, `*.bak`, `*.sqlite*`, `.env*` |
| 2. Comparaison | taille du fichier distant vs local → ne transfère que les changements (`--force` pour tout) |
| 3. Dossiers | créés à distance au besoin, `chmod 755` |
| 4. Transferts | binaire, puis `chmod 644` par fichier |
| 5. `--prune` (optionnel) | supprime sur le serveur les fichiers code absents en local (`database/` n'est jamais touché) |
| 6. Vérifications HTTP | `database/iceanotes.sqlite` et `_SANDBOX/arbo.bat` doivent répondre **403**, `manifest.php` **200** |

Le script **ne touche jamais** à `database/iceanotes.sqlite` ni aux droits de
`database/` : les chmod spéciaux posés une fois sur le serveur
(cf. `install/README.md`) restent en place durablement.
