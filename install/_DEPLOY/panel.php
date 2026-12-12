<?php // /install/_DEPLOY/panel.php
// Panel de déploiement FTP — Localhost UNIQUEMENT (XAMPP, poste dev).
//
// - Verrou : adresse client 127.0.0.1 / ::1 (403 sinon) + _DEPLOY/.htaccess deny all
//   (sur la prod, le dossier n'est jamais servi et le verrou IP frappe aussi).
// - UI générale de l'app : header/footer communs (theme, nav, footer).
// - Progression LIVE : pendant le transfert, chaque ligne (fichier, taille,
//   chmod) est poussée au navigateur au fil de l'eau (flush + auto-scroll).
// - « Se souvenir de moi » : écrit install/_DEPLOY/config.json (jamais versionné).
//   Sinon : identifiants en session + POST uniquement, rien sur disque.
require __DIR__ . '/ftp_lib.php';

// --- Verrou localhost (avant TOUTE sortie) ---
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('<h1 style="font-family:sans-serif">403 — Panel déploy disponible en local uniquement.</h1>');
}

// Racine et bootstrap de l'app (session, config, langue, helpers t()/e())
$ROOT = str_replace('\\', '/', dirname(__DIR__, 2));
$ROOT = realpath($ROOT) ?: $ROOT;
require $ROOT . '/bootstrap.php';

$cfgFile    = __DIR__ . '/config.json';
$example    = __DIR__ . '/config.example.json';
$defaults   = [];
if (is_file($example)) {
    $defaults = json_decode((string) @file_get_contents($example), true) ?: [];
}
$sessionCfg = $_SESSION['deploy_cfg'] ?? [];

// Config courante : fichier local (json, ou php legacy) si présent, sinon session, sinon défauts
$isPost = (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST');
$cfg = array_intersect_key(
    array_merge($defaults, $sessionCfg, $isPost ? [] : deploy_load_config()),
    array_flip(['host', 'port', 'ssl', 'user', 'pass', 'passive', 'remote_root'])
);
foreach (['port' => 21, 'ssl' => true, 'passive' => true, 'remote_root' => '/ITINARY-R'] as $k => $v) {
    $cfg[$k] = $cfg[$k] ?? ($defaults[$k] ?? $v);
}

// --- CSRF ---
if (empty($_SESSION['deploy_csrf'])) { $_SESSION['deploy_csrf'] = bin2hex(random_bytes(16)); }
$TOKEN = $_SESSION['deploy_csrf'];

// ---------- Traitement du POST (validation avant la moindre sortie) ----------
$formErr = '';
if ($isPost) {
    $posted = $_POST['csrf'] ?? '';
    if (!is_string($posted) || !hash_equals($TOKEN, $posted)) { http_response_code(400); exit('Jeton CSRF invalide — recharger la page.'); }

    $cfg = [
        'host'        => trim((string) ($_POST['host'] ?? '')),
        'port'        => (int) ($_POST['port'] ?? 21) ?: 21,
        'ssl'         => !empty($_POST['ssl']),
        'user'        => trim((string) ($_POST['user'] ?? '')),
        'pass'        => (string) ($_POST['pass'] ?? ''),
        'passive'     => !empty($_POST['passive']),
        'remote_root' => '/' . trim((string) ($_POST['remote_root'] ?? '/ITINARY-R'), '/'),
    ];
    $_SESSION['deploy_cfg'] = $cfg;   // en mémoire tant que le navigateur reste ouvert

    if (!empty($_POST['remember'])) {  // « Se souvenir » : écrit config.json (jamais versionné)
        @file_put_contents($cfgFile,
            json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    }

    if (empty($cfg['user']) || empty($cfg['pass']) || empty($cfg['host'])) {
        $formErr = 'Hôte, identifiant et mot de passe sont requis.';
    }
}
$deployNow = $isPost && $formErr === '';

// --- Info réseau : le port FTP est-il joignable depuis CE réseau ? ---
[$portOk, $portMsg] = $deployNow ? [true, ''] : deploy_check_port($cfg);

// ---------- Démarrage de la page ----------
@set_time_limit(0);
if ($deployNow) { ignore_user_abort(false); }

$pageTitle = t('site.deploy') . ' (FTP) - ' . $config['app_name'];
require $ROOT . '/includes/header.php';
?>
<style>
    /* Panel déploy : styles locaux (n'écrasent pas le thème de l'app) */
    .dflp fieldset{border:1px solid var(--color-border,#334155);border-radius:8px;padding:1rem;margin:0 0 1rem;}
    .dflp legend{color:#94a3b8;font-size:.8rem;padding:0 .4rem;}
    .dflp label{display:block;font-size:.8rem;color:#94a3b8;margin:.5rem 0 .2rem;}
    .dflp input[type=text],.dflp input[type=password],.dflp input[type=number]{width:100%;box-sizing:border-box;
        border:1px solid var(--color-border,#334155);border-radius:6px;padding:.45rem .6rem;font-size:.95rem;}
    .dflp .row{display:flex;gap:1rem;} .dflp .row>div{flex:1;}
    .dflp .chk{display:flex;align-items:center;gap:.45rem;font-size:.85rem;margin:.5rem 0;}
    .dflp .chk input{width:auto;}
    .dflp button{background:var(--color-primary,#007bff);border:none;color:#fff;padding:.65rem 1.2rem;
        border-radius:8px;font-size:1rem;cursor:pointer;}
    .dflp button:disabled{opacity:.6;cursor:progress;}
    .dflp pre{border:1px solid var(--color-border,#334155);border-radius:8px;padding:.8rem;font-size:.75rem;
        max-height:24rem;overflow:auto;white-space:pre-wrap;word-break:break-all;text-align:left;}
    .dflp .ok{color:#4ade80;} .dflp .ko{color:#f87171;}
    .dflp .note{color:#64748b;font-size:.75rem;margin-top:1rem;}
    .dflp code{padding:.1rem .3rem;border-radius:4px;font-size:.75rem;}
    .dflp .live{display:flex;align-items:center;gap:.6rem;font-size:.85rem;margin:.25rem 0 .5rem;}
    .dflp .live .dot{width:.7em;height:.7em;border-radius:50%;background:#f59e0b;animation:dflp-blink 1s infinite;}
    @keyframes dflp-blink{50%{opacity:.25;}}
    .dflp-actions{display:flex;align-items:center;flex-wrap:wrap;gap:.6rem;margin:.75rem 0 0;}
    .dflp-actions .ghost{background:transparent;border:1px solid var(--color-border,#334155);color:inherit;
        padding:.45rem .8rem;border-radius:8px;font-size:.85rem;}
    .dflp-actions .ghost:hover{border-color:var(--color-primary,#007bff);color:var(--color-primary,#007bff);}
    .dflp-note-log{color:#64748b;font-size:.72rem;}
    /* display:flex ci-dessus annulait l'attribut hidden : « Déploiement en cours » restait affiché après la fin */
    .dflp [hidden],.dflp-frame [hidden]{display:none !important;}

    /* Formulaire : page normale, qui défile si l'écran est petit (plus aucun texte tronqué) */
    .dflp-main{display:block;padding:.75rem 1.25rem;overflow-y:auto;}
    .dflp-frame{width:100%;max-width:none;height:auto;max-height:none;overflow:visible;flex:none;margin:0;box-sizing:border-box;}
    .dflp form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.8rem;align-content:start;}
    .dflp form>fieldset:last-of-type{grid-column:1/-1;display:flex;flex-wrap:wrap;align-items:center;gap:.2rem 1.5rem;}
    .dflp form>fieldset:last-of-type legend{flex:none;}
    @media (max-width:800px){.dflp form{grid-template-columns:1fr;}}
    .dflp form>.ko{grid-column:1/-1;}
    .dflp form>button{grid-column:1/-1;justify-self:start;}
    .dflp form fieldset{margin:0;min-width:0;}
    .dflp form .row{gap:.8rem;}
    .dflp .chk{flex-wrap:wrap;}
    /* Déploiement en cours : page figée, scroll UNIQUEMENT dans la zone journal */
    .dflp-main.is-run{display:flex;flex-direction:column;overflow:hidden;}
    .is-run .dflp-frame{height:100%;min-height:0;display:flex;flex-direction:column;overflow:hidden;}
    .is-run .dflp-frame>h1,.is-run .dflp-frame>.sub{flex:none;margin-bottom:.5rem;}
    .is-run .dflp{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;overflow:hidden;}
    .is-run .dflp>p,.is-run .dflp>.live{flex:none;}
    .is-run .dflp pre{flex:1 1 auto;min-height:0;max-height:none;margin:.25rem 0 0;}
</style>
<main class="main dflp-main<?= $deployNow ? ' is-run' : '' ?>">
    <?php require_once $ROOT . '/includes/admin_tabs.php'; admin_tabs('/ITINARY-R/admin_9720045/deploy.php');   // onglet « Déploiement » actif (bleu) sur le panel FTP ?>
    <div class="panel dflp-frame">
        <h1><?= e(t('site.deploy')) ?> — FTP</h1>
        <p class="sub" style="color:#94a3b8;font-size:.85rem;margin:.25rem 0 1rem;">
            Transfert du code uniquement <strong>(jamais <code>db/</code> ni <code>storage/</code>)</strong>
            vers <code><?= htmlspecialchars((string) $cfg['host']) ?></code> · accès 127.0.0.1 uniquement.
        </p>

<?php if (!$deployNow): ?>
        <p class="<?= $portOk ? 'ok' : 'ko' ?>" style="background:rgba(148,163,184,.12);border:1px solid var(--color-border,#334155);border-radius:8px;padding:.6rem .8rem;font-size:.85rem;">
            <strong><?= $portOk ? '✔' : '✘' ?></strong> <?= htmlspecialchars((string) $portMsg) ?>
            <a href="<?= e((string) ($_SERVER['SCRIPT_NAME'] ?? '')) ?>?ping=1" style="margin-left:.5rem;">Re-vérifier</a>
        </p>
<?php endif; ?>

        <div class="dflp">
<?php if ($formErr !== ''): ?>
            <p class="ko"><strong><?= e($formErr) ?></strong></p>
<?php endif; ?>

<?php if ($deployNow): ?>
            <?php /* Déploiement : la page (dont le footer sticky) est envoyée EN ENTIER d'abord ;
                     les lignes du journal sont ensuite poussées par de petits <script> au fil de l'eau. */ ?>
            <p class="live" id="dflp-live"><span class="dot"></span> <strong id="dflp-status">Déploiement en cours…</strong></p>
            <pre id="dflp-log"></pre>
            <p id="dflp-result" hidden><strong id="dflp-summary"></strong></p>
            <div class="dflp-actions" id="dflp-actions" hidden>
                <button type="button" class="ghost" id="dflp-copy">📋 Copier le journal</button>
                <button type="button" class="ghost" id="dflp-dl">⬇ Télécharger (.log)</button>
                <span class="dflp-note-log">Journal conservé : <code>install/_DEPLOY/deploy.log</code></span>
            </div>
            <form method="get" id="dflp-back" action="<?= e((string) ($_SERVER['SCRIPT_NAME'] ?? '')) ?>" hidden><button>← Retour au formulaire</button></form>
            <script>
                var dflpLog = document.getElementById('dflp-log');
                var dflpLines = [];
                function dflpLine(s) {                       // appelée par le serveur, une ligne à la fois
                    dflpLines.push(s);
                    dflpLog.appendChild(document.createTextNode(s + "\n"));
                    dflpLog.scrollTop = dflpLog.scrollHeight;
                }
                function dflpDone(ok, summary) {
                    document.getElementById('dflp-live').hidden = true;
                    var r = document.getElementById('dflp-result');
                    r.hidden = false; r.className = ok ? 'ok' : 'ko';
                    document.getElementById('dflp-summary').textContent = summary;
                    document.getElementById('dflp-actions').hidden = false;
                    document.getElementById('dflp-back').hidden = false;
                    document.title = (ok ? '✔ ' : '✘ ') + document.title;
                    dflpLog.scrollTop = dflpLog.scrollHeight;
                }
                var dflpText = function () { return dflpLines.join("\n"); };

                // --- Copier le journal dans le presse-papiers ---
                var btnCopy = document.getElementById('dflp-copy');
                var dflpCopyFallback = function (txt, done) {
                    var ta = document.createElement('textarea');
                    ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0';
                    document.body.appendChild(ta); ta.select();
                    try { document.execCommand('copy'); done(); } catch (e) { alert('Copie impossible — sélection manuelle dans la log.'); }
                    document.body.removeChild(ta);
                };
                btnCopy.addEventListener('click', function () {
                    var txt = dflpText();
                    var done = function () {
                        btnCopy.textContent = '✔ Copié !';
                        setTimeout(function () { btnCopy.textContent = '📋 Copier le journal'; }, 2000);
                    };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(txt).then(done, function () { dflpCopyFallback(txt, done); });
                    } else { dflpCopyFallback(txt, done); }
                });

                // --- Télécharger le journal en .log ---
                document.getElementById('dflp-dl').addEventListener('click', function () {
                    var blob = new Blob([dflpText()], { type: 'text/plain;charset=utf-8' });
                    var a = document.createElement('a');
                    var d = new Date();
                    var two = function (n) { return String(n).padStart(2, '0'); };
                    a.href = URL.createObjectURL(blob);
                    a.download = 'deploy-' + d.getFullYear() + two(d.getMonth() + 1) + two(d.getDate())
                               + '-' + two(d.getHours()) + two(d.getMinutes()) + '.log';
                    document.body.appendChild(a); a.click();
                    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
                });
            </script>
<?php else: ?>
            <form method="post" action="<?= e((string) ($_SERVER['SCRIPT_NAME'] ?? '')) ?>">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($TOKEN) ?>">

                <fieldset>
                    <legend>Serveur</legend>
                    <div class="row">
                        <div><label>Hôte FTP</label><input type="text" name="host" value="<?= htmlspecialchars((string) ($cfg['host'] ?? '')) ?>" required></div>
                        <div><label>Port</label><input type="number" name="port" value="<?= (int) ($cfg['port'] ?? 21) ?>"></div>
                    </div>
                    <div class="row">
                        <div><label>Dossier distant</label><input type="text" name="remote_root" value="<?= htmlspecialchars((string) ($cfg['remote_root'] ?? '/ITINARY-R')) ?>"></div>
                        <div>
                            <label>&nbsp;</label>
                            <label class="chk"><input type="checkbox" name="ssl" <?= !empty($cfg['ssl']) ? 'checked' : '' ?>> FTPS (si dispo)</label>
                            <label class="chk"><input type="checkbox" name="passive" <?= !empty($cfg['passive']) ? 'checked' : '' ?>> Mode passif</label>
                        </div>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Identifiants <?= (is_file($cfgFile) || is_file(__DIR__ . '/config.php')) ? '(recharge du fichier local)' : '(session uniquement)' ?></legend>
                    <div class="row">
                        <div><label>Identifiant</label><input type="text" name="user" value="<?= htmlspecialchars((string) ($cfg['user'] ?? '')) ?>" autocomplete="username" required></div>
                        <div><label>Mot de passe</label><input type="password" name="pass" value="<?= htmlspecialchars((string) ($cfg['pass'] ?? '')) ?>" autocomplete="current-password"></div>
                    </div>
                    <label class="chk" style="margin-top:.7rem;">
                        <input type="checkbox" name="remember" value="1"> Se souvenir de moi
                        (écrit <code>install/_DEPLOY/config.json</code> — jamais versionné)
                    </label>
                </fieldset>

                <fieldset>
                    <legend>Options</legend>
                    <label class="chk"><input type="checkbox" name="dry_run" value="1"> Simulation (--dry-run)</label>
                    <label class="chk"><input type="checkbox" name="force" value="1"> Tout re-transférer (--force)</label>
                    <label class="chk"><input type="checkbox" name="prune" value="1"> Supprimer fichiers distants absents (--prune)</label>
                </fieldset>

                <button>Déployer</button>
            </form>

            <p class="note">Session : identifiants gardés en mémoire tant que le navigateur reste ouvert.
               « Se souvenir » : stockés dans <code>install/_DEPLOY/config.json</code> (exclusions .gitignore / .htaccess),
               comme le CLI <code>ftp.php</code>. Journal : <code>install/_DEPLOY/deploy.log</code>.</p>
<?php endif; ?>
        </div>
    </div>
</main>
<?php require $ROOT . '/includes/footer.php'; ?>
<?php
if ($deployNow) {
    // Page complète déjà affichée (footer sticky compris) : on la pousse au navigateur, puis on déploie
    while (ob_get_level()) { @ob_end_flush(); }
    echo str_pad('', 4096, ' ') . "\n";
    flush();

    $logFile = __DIR__ . '/deploy.log';
    $nLines  = 0;
    $log = function (string $msg) use (&$nLines, $logFile): void {
        $nLines++;
        $line = '[' . sprintf('%03d', $nLines) . '] ' . $msg;
        echo '<script>dflpLine(' . json_encode($line, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ');</script>' . "\n";
        @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
        if (function_exists('ob_flush')) { @ob_flush(); }
        @flush();
    };
    $okRun = false; $summary = '';
    try {
        $res = deploy_run(
            ['root' => $ROOT] + $cfg,
            ['dry_run' => !empty($_POST['dry_run']), 'force' => !empty($_POST['force']), 'prune' => !empty($_POST['prune'])],
            $log
        );
        $okRun   = !count($res['errors']);
        $summary = $res['up'] . ' transfert(s)' . (!empty($_POST['prune']) ? ', ' . $res['del'] . ' suppression(s)' : '')
                 . (count($res['errors']) ? ' — ERREURS : ' . count($res['errors']) : '');
    } catch (RuntimeException $e) {
        $summary = $e->getMessage();
        $log('ERREUR : ' . $summary);
    }
    echo '<script>dflpDone(' . ($okRun ? 'true' : 'false') . ',' . json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . ');</script>' . "\n";
}
?>
