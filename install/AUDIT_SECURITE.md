# Audit de sécurité — ICEANOTES

*Audit statique du code : injection SQL, XSS, CSRF, authentification/sessions, fichiers sensibles,
configuration serveur. Périmètre : **v0.72**, audit ré-exécuté le **2026-12-12**.*

## Synthèse

| Domaine | État | Détail |
|---|---|---|
| Injection SQL | OK | PDO + requêtes préparées partout ; les seuls `query()/exec()` dynamiques sont dans `_SANDBOX/` (variables internes, liste de tables fixe) et ce dossier est « deny all » |
| XSS | OK | Helper `e()` (htmlspecialchars ENT_QUOTES) sur toutes les sorties ; aucun `echo $_GET/$_POST` brut ; `$error` de login.php échappé |
| Open redirect | OK | Aucun `Location:` construit depuis une superglobale |
| CSRF | Acceptable | Cookies `SameSite=Lax` (les POST cross-site ne sont pas authentifiés) ; pas de token CSRF par formulaire — à renforcer si passage en `SameSite=None` |
| Fixation de session | **Corrigé** | `session_regenerate_id(true)` après login (mot de passe + remember-me) |
| Force brute login | **Corrigé** | Throttle 5 tentatives / 15 min par session |
| Cookies | **Corrigé** | `Secure` ajouté quand HTTPS (session + remember_token/remember_email) ; `HttpOnly` + `SameSite=Lax` déjà en place |
| Sessions | OK | Timeout d'inactivité 1h, `session_unset()/destroy()` à l'expiration et au logout ; token remember stocké hashé (sha256), supprimé au logout |
| Fichiers sensibles | OK | `.htaccess` racine (dotfiles bloqués), `database/`, `_SANDBOX/`, `install/_DEPLOY/` en « deny all » ; `*.sqlite*`, secrets `_DEPLOY` et logs hors git |
| Énumération utilisateurs | Faible | Message générique « Identifiants invalides » ; le message « Accès non autorisé » révèle qu'un compte existe mais est à rôle restreint — acceptable |

## Corrections appliquées le 2026-12-12 (v0.6)

1. `actions/login_action.php` : `session_regenerate_id(true)` après authentification réussie ; throttle 5 tentatives / 15 min ; flag `Secure` sur les cookies en HTTPS.
2. `includes/auth.php` : `session_regenerate_id(true)` lors de la restauration de session par remember-me ; flag `Secure` sur le cookie de session en HTTPS.
3. `.htaccess` racine + `database/.htaccess` + `_SANDBOX/.htaccess` renforcé (« deny all ») ; `.gitignore` exclut `*.sqlite*`, `install/_DEPLOY/config.json`, `deploy.log`.

## Recommandations restantes (non bloquantes)

- Ajouter des tokens CSRF par formulaire si l'app doit un jour fonctionner avec des cookies cross-site.
- Rate limiting côté serveur (IP) en complément du throttle par session, en prod.
- Forcer HTTPS (HSTS) sur `vinc.kinneri.com` pour que le flag `Secure` soit effectif.
- Re-dater cet audit à chaque version (cppDEP).
