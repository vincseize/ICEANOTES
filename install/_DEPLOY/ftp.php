<?php // /install/_DEPLOY/ftp.php
// Déploiement FTP (CLI) — la logique est dans ftp_lib.php (partagée avec panel.php).
//
//   php install/_DEPLOY/ftp.php               transfère les fichiers modifiés/nouveaux
//   php install/_DEPLOY/ftp.php --list        liste les fichiers code pris en compte (sans connexion)
//   php install/_DEPLOY/ftp.php --dry-run     simulation
//   php install/_DEPLOY/ftp.php --force       re-transfère tout
//   php install/_DEPLOY/ftp.php --prune       supprime aussi les fichiers code distants disparus en local
//   php install/_DEPLOY/ftp.php --seed        enregistre l'état local comme déjà en ligne (manifeste ; juste après un déploiement complet)
//
// Identifiants : install/_DEPLOY/config.json (copie de config.example.json, non versionné ;
// config.php legacy accepté aussi).
// Version graphique : http://127.0.0.1/ICEANOTES/install/_DEPLOY/panel.php (localhost uniquement).

if (PHP_SAPI !== 'cli') { exit("CLI uniquement.\n"); }
require __DIR__ . '/ftp_lib.php';

// NB : shortopts = null (pas '') et longue options sans '=> false' — sur PHP 8.2/Windows,
// getopt('', ['a'=>false,'b'=>false]) ne parse RIEN (options toutes booléennes explicites).
$options = getopt(null, ['dry-run', 'force', 'prune', 'list', 'help', 'seed'], $optind);
$LIST  = array_key_exists('list', $options);

if (isset($options['help'])) { usage(); exit(0); }
function usage(): void {
    echo <<<TXT
Déploiement FTP ICEANOTES (code uniquement, jamais database/ ni _SANDBOX/ ni _DEPLOY/)
  php install/_DEPLOY/ftp.php [--list] [--dry-run] [--force] [--prune] [--seed]
  Panel web (localhost) : /ICEANOTES/install/_DEPLOY/panel.php

TXT;
}

$ROOT = str_replace('\\', '/', dirname(__DIR__, 2));
$ROOT = realpath($ROOT) ?: $ROOT;
$DEPLOY_DIR = __DIR__;

// --- --list : quels fichiers code locaux pris en compte (aucune connexion) ---
if ($LIST) {
    $local = deploy_collect_local($ROOT);
    foreach (array_keys($local) as $rel) { echo $rel . "\n"; }
    echo count($local) . " fichier(s) code pris en compte (hors db/, storage/, _SANDBOX, _DEPLOY…)\n";
    exit(0);
}

// --- Config (non versionnée) : config.json (ou config.php legacy) ---
$cfgFile = is_file($DEPLOY_DIR . '/config.json') ? $DEPLOY_DIR . '/config.json' : $DEPLOY_DIR . '/config.php';
if (!is_file($cfgFile)) {
    exit("Manque install/_DEPLOY/config.json — copier config.example.json en config.json et y mettre les identifiants.\n");
}
$cfg = deploy_load_config();
foreach (['host', 'user', 'pass', 'remote_root'] as $k) {
    if (empty($cfg[$k])) { exit(basename($cfgFile) . " : clé « $k » manquante.\n"); }
}

// --- --seed : manifeste = état local actuel (aucune connexion) ---
if (array_key_exists('seed', $options)) {
    echo deploy_manifest_seed(['root' => $ROOT] + $cfg) . " fichier(s) enregistrés dans " . basename(deploy_manifest_file($cfg)) . "\n";
    exit(0);
}

$logFile = $DEPLOY_DIR . '/deploy.log';
$log = function (string $msg) use ($logFile): void {
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg;
    echo $line . "\n";
    @file_put_contents($logFile, $line . "\n", FILE_APPEND);
};

// --- Info réseau : port FTP joignable ? (box / partage de connexion bloquent parfois) ---
[$portOk, $portMsg] = deploy_check_port($cfg);
$log(($portOk ? 'OK  ' : 'ATTENTION  ') . $portMsg);

try {
    $res = deploy_run(
        ['root' => $ROOT] + $cfg,
        ['dry_run' => array_key_exists('dry-run', $options), 'force' => array_key_exists('force', $options), 'prune' => array_key_exists('prune', $options)],
        $log
    );
    exit(count($res['errors']) ? 1 : 0);
} catch (RuntimeException $e) {
    $log($e->getMessage());
    exit(1);
}
