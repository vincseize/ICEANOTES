<?php // /install/_DEPLOY/sync_lib.php
// Test de synchro local ⇄ distant (LECTURE SEULE : rien n'est écrit, ni en local ni sur le serveur).
// Le distant est la référence. S'appuie sur ftp_lib.php (existant) : deploy_collect_local, deploy_connect,
// deploy_remote_files, deploy_excluded, deploy_in_excluded_dir. db/, storage/, _SANDBOX, _DEPLOY : jamais comparés.
require_once __DIR__ . '/ftp_lib.php';

/** Le déploiement n'existe qu'en local (XAMPP) : jamais depuis le serveur distant. */
if (!function_exists('deploy_is_local')) { function deploy_is_local(): bool {
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return PHP_SAPI === 'cli' || in_array($ip, ['127.0.0.1', '::1'], true);
} }

/** Empreintes d'un contenu : [brute, normalisée (fins de ligne CRLF → LF)]. */
function deploy_hashes(string $data): array {
    return [md5($data), md5(str_replace("\r\n", "\n", $data))];
}

/** Version lue dans un contenu config/app.json (chaîne) : « V0.7.9 » ou ''. */
function deploy_version_of(?string $json): string {
    if ($json === null || $json === false) { return ''; }
    $j = json_decode($json, true);
    return is_array($j) ? (string) ($j['app_version'] ?? '') : '';
}

/** Contenu d'un fichier distant (chaîne) ou null si illisible. */
function deploy_remote_read($conn, string $remotePath): ?string {
    $tmp = fopen('php://temp', 'w+b');
    if (!$tmp) { return null; }
    $ok = @ftp_fget($conn, $tmp, $remotePath, FTP_BINARY, 0);
    $data = null;
    if ($ok) { rewind($tmp); $data = (string) stream_get_contents($tmp); }
    fclose($tmp);
    return $data;
}

/** Compare le contenu local / distant : 'same' | 'eol' (ne diffère que par les fins de ligne) | 'diff' | 'error'. */
function deploy_compare_content($conn, string $remotePath, string $localPath): string {
    $r = deploy_remote_read($conn, $remotePath);
    $l = @file_get_contents($localPath);
    if ($r === null || $l === false) { return 'error'; }
    [$rh, $rn] = deploy_hashes($r);
    [$lh, $ln] = deploy_hashes($l);
    if ($rh === $lh) { return 'same'; }
    return $rn === $ln ? 'eol' : 'diff';
}

/** Test de synchro (lecture seule) : compare le code local au serveur, le distant étant la référence.
 *  Retourne ['same'=>n, 'eol'=>[...], 'diff'=>[rel=>[...]], 'only_local'=>[...], 'only_remote'=>[...], 'errors'=>n]. */
function deploy_sync_check(array $cfg, callable $log, bool $deep = true): array {
    $ROOT = (string) $cfg['root'];
    $remoteRoot = '/' . trim((string) $cfg['remote_root'], '/');
    $local = deploy_collect_local($ROOT);
    $log('=== Test de synchro : local ⇄ ' . $cfg['host'] . ':' . $remoteRoot . ' (lecture seule) ===');
    $conn = deploy_connect($cfg);
    if (!@ftp_chdir($conn, $remoteRoot)) {
        ftp_close($conn);
        throw new RuntimeException("ÉCHEC : dossier distant absent ($remoteRoot)");
    }
    $verL = deploy_version_of(is_file($ROOT . '/config/app.json') ? (string) file_get_contents($ROOT . '/config/app.json') : null);
    $verR = deploy_version_of(deploy_remote_read($conn, $remoteRoot . '/config/app.json'));
    $log('Version : locale ' . ($verL !== '' ? $verL : '?') . ' / distante ' . ($verR !== '' ? $verR : 'absente ou illisible')
        . ($verL !== '' && $verL === $verR ? ' (identiques)' : ' → config/app.json sera transféré'));
    $log('Analyse des fichiers distants…');
    $remote = deploy_remote_files($conn, '', function (string $dir, int $total) use ($log): void {
        $log('  scan ' . $dir . ' (' . $total . ' fichier(s) vus)');
    });
    $log(count($remote) . ' fichier(s) distant(s), ' . count($local) . ' fichier(s) local(aux).');

    $out = ['same' => 0, 'eol' => [], 'diff' => [], 'only_local' => [], 'only_remote' => [], 'errors' => 0];
    $fmt = static fn(int $t): string => $t > 0 ? date('Y-m-d H:i', $t) : '?';
    $i = 0;
    foreach ($local as $rel => $info) {
        if (!array_key_exists($rel, $remote)) { $out['only_local'][] = $rel; continue; }
        $rSize = $remote[$rel];
        if (!$deep && $rSize === $info['size']) { $out['same']++; continue; }
        if (++$i % 25 === 0) { $log('  contrôle du contenu… ' . $i); }
        $c = $deep ? deploy_compare_content($conn, $remoteRoot . '/' . $rel, $ROOT . '/' . $rel) : 'diff';
        if ($c === 'same') { $out['same']++; }
        elseif ($c === 'eol') { $out['eol'][] = $rel; }
        elseif ($c === 'error') { $out['errors']++; $log("  ERREUR lecture : $rel"); }
        else {
            $rm = @ftp_mdtm($conn, $remoteRoot . '/' . $rel);
            $out['diff'][$rel] = [
                'l_size' => $info['size'], 'l_time' => $info['mtime'],
                'r_size' => $rSize, 'r_time' => $rm > 0 ? $rm : 0,
            ];
        }
    }
    foreach (array_keys($remote) as $rel) {
        if (!isset($local[$rel]) && !deploy_excluded($rel, false) && !deploy_in_excluded_dir($rel)) { $out['only_remote'][] = $rel; }
    }
    ftp_close($conn);

    foreach ($out['diff'] as $rel => $d) {
        $log('[DIFFÉRENT] ' . $rel . ' — local ' . $fmt($d['l_time']) . ' (' . $d['l_size'] . ' o) / distant '
           . $fmt($d['r_time']) . ' (' . ($d['r_size'] === false ? '?' : $d['r_size']) . ' o)');
    }
    foreach ($out['eol'] as $rel)         { $log('[FINS DE LIGNE] ' . $rel . ' — même contenu, CRLF/LF seulement'); }
    foreach ($out['only_local'] as $rel)  { $log('[LOCAL SEULEMENT] ' . $rel . ' — absent du serveur (nouveau, à déployer)'); }
    foreach ($out['only_remote'] as $rel) { $log('[DISTANT SEULEMENT] ' . $rel . ' — absent en local (ajouté à la main sur le serveur ?)'); }
    $log('=== Bilan : ' . $out['same'] . ' identique(s), ' . count($out['diff']) . ' différent(s), '
       . count($out['eol']) . ' fins de ligne, ' . count($out['only_local']) . ' local seulement, '
       . count($out['only_remote']) . ' distant seulement' . ($out['errors'] ? ', ' . $out['errors'] . ' erreur(s)' : '') . ' ===');
    $log('À transférer : ' . (count($out['diff']) + count($out['only_local'])) . ' fichier(s) ('
       . count($out['diff']) . ' modifié(s) + ' . count($out['only_local']) . ' nouveau(x)).');
    $log(!count($out['diff']) && !count($out['only_local']) && !count($out['only_remote']) && !$out['errors']
        ? 'VERDICT : local et distant sont synchronisés.'
        : 'VERDICT : écarts détectés (le distant fait référence ; rien n\'a été modifié).');
    return $out;
}


/** Aperçu rapide (lecture seule, comparaison par taille uniquement) : liste numérotée des fichiers
 *  qui seraient transférés vers le serveur. Rapide (1 requête par dossier, pas de lecture de contenu) :
 *  un fichier « identique » ici peut encore différer par son contenu — le test approfondi le vérifie. */
function deploy_sync_preview(array $cfg, callable $log): array {
    $ROOT = (string) $cfg['root'];
    $remoteRoot = '/' . trim((string) $cfg['remote_root'], '/');
    $local = deploy_collect_local($ROOT);
    $log('=== Aperçu : fichiers qui seraient transférés vers ' . $cfg['host'] . ':' . $remoteRoot . ' (lecture seule) ===');
    $verL = deploy_version_of(is_file($ROOT . '/config/app.json') ? (string) file_get_contents($ROOT . '/config/app.json') : null);
    $log('Version locale : ' . ($verL !== '' ? $verL : '?'));
    $conn = deploy_connect($cfg);
    if (!@ftp_chdir($conn, $remoteRoot)) {
        ftp_close($conn);
        throw new RuntimeException("ÉCHEC : dossier distant absent ($remoteRoot)");
    }
    $log('Analyse des fichiers distants…');
    $remote = deploy_remote_files($conn, '', function (string $dir, int $total) use ($log): void {
        $log('  scan ' . $dir . ' (' . $total . ' fichier(s) vus)');
    });
    $verR = deploy_version_of(deploy_remote_read($conn, $remoteRoot . '/config/app.json'));
    $log('Version distante : ' . ($verR !== '' ? $verR : 'absente ou illisible')
        . ($verL !== '' && $verL === $verR ? ' (identique à la locale)' : ' → app.json sera transféré'));

    $send = [];
    $onlyRemote = 0;
    foreach ($local as $rel => $info) {
        if (!array_key_exists($rel, $remote)) {
            $send[$rel] = ['kind' => 'NOUVEAU', 'l' => (int) $info['size'], 'r' => null];
        } elseif ((int) $remote[$rel] !== (int) $info['size']) {
            $send[$rel] = ['kind' => 'MODIFIÉ', 'l' => (int) $info['size'], 'r' => (int) $remote[$rel]];
        }
    }
    foreach ($remote as $rel => $size) {
        if (!isset($local[$rel]) && !deploy_excluded($rel, false) && !deploy_in_excluded_dir($rel)) { $onlyRemote++; }
    }
    // config/app.json : toujours vérifié par le contenu — même taille mais version différente
    // est le piège classique (V0.7.3 → V0.7.9 ne change pas la longueur de la chaîne).
    if (isset($local['config/app.json'])) {
        $c = deploy_compare_content($conn, $remoteRoot . '/config/app.json', $ROOT . '/config/app.json');
        if ($c === 'diff' && !isset($send['config/app.json'])) {
            $send['config/app.json'] = ['kind' => 'MODIFIÉ (version)', 'l' => (int) $local['config/app.json']['size'], 'r' => (int) $remote['config/app.json']];
            ksort($send);
        }
    }
    ftp_close($conn);
    $kb = static fn(int $b): string => $b >= 1024 ? number_format($b / 1024, 1) . ' Ko' : $b . ' o';
    $i = 0;
    $bytes = 0;
    foreach ($send as $rel => $d) {
        $i++;
        $log(sprintf('  %2d. [%s] %s — %s%s', $i, $d['kind'], $rel, $kb($d['l']),
            $d['r'] !== null ? ' (distant : ' . $kb($d['r']) . ')' : ''));
        $bytes += $d['l'];
    }
    if ($onlyRemote) { $log($onlyRemote . ' fichier(s) existent sur le serveur mais pas en local (non touchés).'); }
    $log($i > 0
        ? "=== $i fichier(s) seraient transférés (" . $kb($bytes) . ') ==='
        : '=== Rien à transférer : tout est à jour (contenu exact non vérifié ici) ===');
    return ['send' => array_keys($send), 'bytes' => $bytes, 'only_remote' => $onlyRemote];
}

/** Test de la connexion FTP, étape par étape (lecture seule ; $write = crée puis supprime un petit fichier témoin). */
function deploy_ftp_test(array $cfg, callable $log, bool $write = false): void {
    $host = (string) ($cfg['host'] ?? '');
    $port = (int) ($cfg['port'] ?? 21);
    $root = '/' . trim((string) ($cfg['remote_root'] ?? ''), '/');
    $log('=== Test FTP ' . ($write ? '+ écriture ' : '') . ': ' . $host . ':' . $port . ' ===');
    $log((function_exists('ftp_connect') ? 'OK ' : 'ÉCHEC ') . 'extension PHP ftp');
    if (!function_exists('ftp_connect')) { return; }
    $log(((bool) ($cfg['ssl'] ?? false) ? 'FTPS (TLS) demandé' : 'FTP simple (sans TLS)')
        . (($cfg['ssl'] ?? false) && !function_exists('ftp_ssl_connect') ? ' — ftp_ssl_connect absent : repli en FTP simple' : ''));
    [$ok, $msg] = deploy_check_port($cfg);
    $log(($ok ? 'OK ' : 'ÉCHEC ') . $msg);
    if (!$ok) { return; }
    $t0 = microtime(true);
    $conn = deploy_connect($cfg);                       // lève une exception claire si hôte / identifiants KO
    $log('OK connexion + identifiants (' . round((microtime(true) - $t0) * 1000) . ' ms), mode ' . (($cfg['passive'] ?? true) ? 'passif' : 'actif'));
    $sys = @ftp_systype($conn);
    if ($sys) { $log('Serveur : ' . $sys); }
    $pwd = @ftp_pwd($conn);
    $log('Dossier de départ : ' . ($pwd === false ? '?' : $pwd));
    if (!@ftp_chdir($conn, $root)) {
        $log('ÉCHEC dossier distant « ' . $root . ' » introuvable (vérifier remote_root).');
        ftp_close($conn);
        return;
    }
    $items = @ftp_nlist($conn, '.');
    $log('OK dossier ' . $root . ' : ' . (is_array($items) ? count($items) : '?') . ' élément(s)'
        . (is_array($items) && in_array('bootstrap.php', array_map('basename', $items), true) ? ' (bootstrap.php présent : bonne racine)' : ' (bootstrap.php absent : racine à vérifier)'));
    if ($write) {
        $name = '.sync_test_' . bin2hex(random_bytes(4)) . '.tmp';
        $tmp = fopen('php://temp', 'w+b');
        fwrite($tmp, 'itinary-r sync test'); rewind($tmp);
        if (@ftp_fput($conn, $name, $tmp, FTP_BINARY)) {
            $log('OK écriture du fichier témoin ' . $name);
            $log(@ftp_delete($conn, $name) ? 'OK suppression du fichier témoin' : 'ATTENTION : fichier témoin non supprimé (à effacer à la main)');
        } else {
            $log('ÉCHEC écriture : droits insuffisants sur ' . $root);
        }
        fclose($tmp);
    }
    ftp_close($conn);
    $log('VERDICT : FTP opérationnel.');
}

/** V0.9.8 : fichiers inutiles / intrus sur le serveur (lecture seule).
 *  Le déploiement n'envoie jamais de fichier absent du local, mais le serveur peut
 *  accumuler des restes : anciens essais, .bak/.log, dossiers créés à la main,
 *  marqueur _.attente d'un déploiement interrompu, anciens dossiers <nomclient>_<6 car>
 *  encore à la racine (aujourd'hui les sites vivent dans websites/).
 *  Catégories : junk (candidats à la suppression), sites (anciens dossiers clients à
 *  déplacer vers websites/ — JAMAIS supprimés), attente (marqueur _.attente),
 *  keep (légitimes côté serveur : .well-known…). Rien n'est modifié ici. */
function deploy_junk_check(array $cfg, callable $log): array {
    $ROOT = (string) $cfg['root'];
    $remoteRoot = '/' . trim((string) $cfg['remote_root'], '/');
    $local = deploy_collect_local($ROOT);
    $log('=== Fichiers inutiles sur ' . $cfg['host'] . ':' . $remoteRoot . ' (lecture seule) ===');
    $conn = deploy_connect($cfg);
    if (!@ftp_chdir($conn, $remoteRoot)) {
        ftp_close($conn);
        throw new RuntimeException("ÉCHEC : dossier distant absent ($remoteRoot)");
    }
    $log('Analyse des fichiers distants…');
    $remote = deploy_remote_files($conn, '', function (string $dir, int $total) use ($log): void {
        $log('  scan ' . $dir . ' (' . $total . ' fichier(s) vus)');
    });

    $out = ['junk' => [], 'sites' => [], 'attente' => [], 'keep' => []];
    $kb = static fn($b): string => $b === false ? '?' : ($b >= 1024 ? number_format($b / 1024, 1) . ' Ko' : $b . ' o');

    // Racine : dossiers non listés par deploy_remote_files (exclus) à examiner à part
    $rootItems = @ftp_nlist($conn, '.');
    foreach ((array) $rootItems as $item) {
        $name = trim(basename(str_replace('\\', '/', $item)));
        if ($name === '' || $name === '.' || $name === '..') { continue; }
        if (preg_match('/^[a-z0-9-]{1,20}_[a-z0-9]{6}$/i', $name) && @ftp_chdir($conn, $name)) {
            $n = count(deploy_remote_files($conn, $name, null));
            @ftp_cdup($conn);
            $out['sites'][$name] = $n;          // ancien emplacement → à déplacer, jamais supprimé
        } elseif ($name === '_.attente' && !@ftp_chdir($conn, $name)) {
            $out['attente'][$name] = @ftp_size($conn, $name);   // résidu d'un déploiement interrompu
        }
    }

    foreach ($remote as $rel => $size) {
        if (array_key_exists($rel, $local)) { continue; }                    // code normal
        if (deploy_excluded($rel, false) || deploy_in_excluded_dir($rel)) { continue; }
        if (strpos($rel, '.well-known/') === 0) { $out['keep'][] = $rel; continue; }   // ACME / certificats
        $out['junk'][$rel] = $size;
    }
    ftp_close($conn);

    foreach ($out['junk'] as $rel => $size)  { $log('[INUTILE ?] ' . $rel . ' — ' . $kb($size) . ' (absent du local)'); }
    foreach ($out['sites'] as $name => $n)   { $log('[SITE CLIENT] ' . $name . "/ — $n fichier(s) : ancien emplacement, à DÉPLACER vers websites/$name (jamais supprimé ici)"); }
    foreach ($out['attente'] as $name => $s) { $log('[PAGE D ATTENTE] ' . $name . ' — marqueur résidu : le site est bloqué en 503, suppression = remise en service'); }
    foreach ($out['keep'] as $rel)           { $log('[CONSERVÉ] ' . $rel . ' — légitime côté serveur'); }
    $log('=== Bilan : ' . count($out['junk']) . ' fichier(s) potentiellement inutile(s), '
       . count($out['sites']) . ' ancien(s) dossier(s) client(s) à la racine, '
       . count($out['attente']) . ' marqueur(s) _.attente ===');
    $log(!count($out['junk']) && !count($out['sites']) && !count($out['attente'])
        ? 'VERDICT : rien à signaler, le serveur est propre.'
        : 'VERDICT : passez en revue la liste ci-dessus ; la suppression ne se fait que via le bouton de nettoyage (confirmation obligatoire).');
    return $out;
}

/** V0.9.8 : suppression effective des fichiers « inutiles » listés par deploy_junk_check().
 *  Double sécurité : chaque chemin est revérifié (absent du local, pas dans un dossier
 *  exclu, pas un dossier client, pas un dossier — ftp_delete ne supprime que des fichiers).
 *  Le marqueur _.attente est admis explicitement (remet le site en service). */
function deploy_junk_clean(array $cfg, callable $log, array $rels): int {
    $ROOT = (string) $cfg['root'];
    $remoteRoot = '/' . trim((string) $cfg['remote_root'], '/');
    $local = deploy_collect_local($ROOT);
    $log('=== Nettoyage de ' . $cfg['host'] . ':' . $remoteRoot . ' ===');
    $conn = deploy_connect($cfg);
    if (!@ftp_chdir($conn, $remoteRoot)) {
        ftp_close($conn);
        throw new RuntimeException("ÉCHEC : dossier distant absent ($remoteRoot)");
    }
    $remote = deploy_remote_files($conn, '', null);
    $done = 0;
    foreach ($rels as $rel) {
        $rel = trim((string) $rel);
        if ($rel === '' || strpos($rel, '..') !== false || strpos($rel, '\\') !== false) { $log('[IGNORÉ] ' . $rel . ' — chemin suspect'); continue; }
        if (!isset($remote[$rel])) { $log('[IGNORÉ] ' . $rel . ' — absent du serveur (déjà supprimé ?)'); continue; }
        if (array_key_exists($rel, $local)) { $log('[IGNORÉ] ' . $rel . ' — existe en local, jamais supprimé'); continue; }
        if (deploy_in_excluded_dir($rel)) { $log('[IGNORÉ] ' . $rel . ' — dossier protégé'); continue; }
        if (preg_match('/^[a-z0-9-]{1,20}_[a-z0-9]{6}$/i', explode('/', $rel)[0])) { $log('[IGNORÉ] ' . $rel . ' — dossier client (déplacer, pas supprimer)'); continue; }
        if (@ftp_delete($conn, $remoteRoot . '/' . $rel)) { $done++; $log('[SUPPRIMÉ] ' . $rel); }
        else { $log('[ÉCHEC] ' . $rel . ' — suppression impossible (dossier ? droits ?)'); }
    }
    ftp_close($conn);
    $log("=== Terminé : $done fichier(s) supprimé(s) ===");
    return $done;
}
