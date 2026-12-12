# TODO — ICEANOTES

Suivi des tâches, bug fixes et milestones. Check à chaque cycle cppDEP (commit → pull → push → deploy),
avec incrément de version (+0.1) dans `config/app.json` (`app_version`).

## Version en cours : v0.7 (branche V0.7)

## À faire

- [ ] `config/urls.json` : centraliser les URLs local / prod (`local`, `remote`, `public: "auto"`) — remote connu : `http://vinc.kinneri.com/ICEANOTES/`
- [ ] `manifest.json` : chemins en dur `/ICEANOTES/...` → générer depuis la config avec URL auto
- [ ] `includes/footer.php` : afficher le lien GitHub (`github_url` de `config/app.json`)
- [ ] `install/README.md` : remplacer les références ITINARY-R par ICEANOTES (URLs, chemins)
- [ ] `install/AGENTS.md` : adapter la checklist à ICEANOTES (références ITINARY-R restantes)
- [ ] Recommandations audit : HSTS/HTTPS en prod, rate limiting IP, tokens CSRF par formulaire
- [ ] Vérifier traductions fr/en/es complètes après chaque évolution de l'interface

## Fait récemment

- 2026-12-12 — audit sécurité v0.6 (voir `install/AUDIT_SECURITE.md`) : `session_regenerate_id` au login + remember-me, throttle 5/15min sur le login, flag `Secure` cookies en HTTPS
- v0.6 : hygiène pré-cppDEP — `.gitignore` (sqlite, secrets `_DEPLOY`), `.htaccess` racine + `database/` + `_SANDBOX/` « deny all », clé `app_version` dans `config/app.json`
- v0.6 : traductions vérifiées (dernier commit « Tradutions verif check »)
