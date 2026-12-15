<?php // /install/_DEPLOY/ftp_lib.php
// Coeur du déploiement FTP, partagé entre le CLI (ftp.php) et le panel web (panel.php).
// Transfert du CODE uniquement — jamais db/, ni storage/.

const DEPLOY_EXCLUDE_DIRS = [   // tout en minuscules : comparaison sur un chemin lowerisé
    '.git', '.vibe', '.idea', '.vscode', 'nbproject',
    '_sandbox',      // outils CLI de dev — jamais servis
    'unittests',    // ICEANOTES : tests PHPUnit — jamais en prod
    'db',            // base SQLite : jamais écrasée par FTP (droits 660/770 préservés)
    'database',      // ICEANOTES : dossier des bases/dumps SQLite — jamais déployé
    'storage',       // contenu clients + tuiles : pareil (770/775 préservés)
    '_deploy',       // ce dossier lui-même (config/identifiants !)
    'websites',      // sites web des clients (includes/website.php) : créés sur le serveur, jamais touchés
    'tmp', 'temp',
];

const DEPLOY_EXCLUDE_FILES_PAT = [
    '\.env(\..+)?$',            // .env, .env.local…
    '\.sqlite3?(-\w+)?$',       // bases + journaux SQLite
    '\.(log|bak|tmp|key|md5|ini|sql)$',   // .sql : dumps de base jamais en prod
    '^chmod_fix\.php$',         // outil chmod temporaire : jamais en prod
    '^_\.attente$',             // V0.9.82 : marqueur page d'attente, géré par deploy_run seul
    '^Thumbs\.db$', '^\.DS_Store$',
    '^translate\.json$',         // V0.9.940 : config LibreTranslate locale uniquement (jamais en prod)
];

/** Charge les identifiants FTP : config.json d'abord, config.php (legacy) ensuite. */
function deploy_load_config(): array {
    $json = __DIR__ . '/config.json';
    if (is_file($json)) {
        $cfg = json_decode((string) @file_get_contents($json), true);
        if (is_array($cfg)) { return $cfg; }
    }
    $php = __DIR__ . '/config.php';
    if (is_file($php)) {
        $cfg = require $php;
        if (is_array($cfg)) { return $cfg; }
    }
    return [];
}

/** Un chemin contient-il un dossier exclu (db, storage, _SANDBOX, .git…) ? */
function deploy_in_excluded_dir(string $relPath): bool {
    $segs = explode('/', strtolower(str_replace('\\', '/', $relPath)));
    foreach ($segs as $seg) {
        if (in_array($seg, DEPLOY_EXCLUDE_DIRS, true)) { return true; }
    }
    return false;
}

/** Un chemin relatif est-il exclu du déploiement ? */function deploy_excluded(string $relPath, bool $isDir): bool {
    $relPath = str_replace('\\', '/', strtolower($relPath));
    if ($isDir) { return deploy_in_excluded_dir($relPath); }
    foreach (DEPLOY_EXCLUDE_FILES_PAT as $pat) {
        if (preg_match('~' . $pat . '~i', basename($relPath))) { return true; }
    }
    return false;
}

/** Parcours local → [relPath => [size, mtime]] (code uniquement) */
function deploy_collect_local(string $ROOT): array {
    $relOf = static function (string $path) use ($ROOT): string {
        return trim(substr(str_replace('\\', '/', $path), strlen($ROOT) + 1), '/');
    };
    $local = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($ROOT, FilesystemIterator::SKIP_DOTS),
            function (SplFileInfo $f, bool $k, $it) use ($ROOT, $relOf): bool {
                if ($f->isDir()) { return !deploy_excluded($relOf($f->getPathname()), true); }
                return true;
            }
        ),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $f) {
        /** @var SplFileInfo $f */
        if (!$f->isFile()) { continue; }
        $rel = $relOf($f->getPathname());
        if (deploy_excluded($rel, false)) { continue; }
        $local[$rel] = ['size' => $f->getSize(), 'mtime' => $f->getMTime()];
    }
    ksort($local);
    return $local;
}

/** Connexion FTP(S) ; RuntimeException si échec. */
/** Test joignabilité du port FTP (RAPIDE) : [ok, message]. Réseau box / partage de
 connexion mobile bloquent parfois les ports FTP sortants — à afficher en info. */
function deploy_check_port(array $cfg, int $timeout = 4): array {
    $host = (string) ($cfg['host'] ?? '');
    $port = (int) ($cfg['port'] ?? 21);
    if ($host === '') { return [false, 'Hôte non renseigné — test du port impossible.']; }
    $errno = 0; $errStr = '';
    $sock = @fsockopen($host, $port, $errno, $errStr, $timeout);
    if (is_resource($sock)) { fclose($sock); return [true, "Port FTP $port joignable sur $host."]; }
    $why = $errno === 111 || stripos($errStr, 'refused') !== false
        ? 'connexion refusée par le serveur'
        : ($errno === 110 || stripos($errStr, 'timed') !== false || $errStr === ''
            ? 'aucune réponse (filtre probable)'
            : mb_substr(trim($errStr), 0, 80));
    return [false, "Port FTP $port non joignable sur $host — $why. "
        . 'Un réseau de box, un pare-feu ou un partage de connexion mobile bloque parfois les ports '
        . 'FTP sortants : essaie un autre réseau (Wi-Fi différent ou données mobiles directes).'];
}

function deploy_connect(array $cfg) {
    $host = (string) $cfg['host'];
    $conn = (($cfg['ssl'] ?? true) && function_exists('ftp_ssl_connect'))
        ? @ftp_ssl_connect($host, (int) ($cfg['port'] ?? 21), 15)
        : false;
    if (!$conn) { $conn = @ftp_connect($host, (int) ($cfg['port'] ?? 21), 15); }
    if (!$conn) { throw new RuntimeException("ÉCHEC connexion FTP à $host"); }
    if (!@ftp_login($conn, (string) $cfg['user'], (string) $cfg['pass'])) {
        @ftp_close($conn);
        throw new RuntimeException('ÉCHEC identifiants FTP');
    }
    @ftp_pasv($conn, (bool) ($cfg['passive'] ?? true));
    return $conn;
}

/** Liste exhaustive des fichiers distants, cwd = racine → [relPath => size|false]
 *  NB : clés = chemin relatif complet, pas le nom de fichier seul.
 *  $onDir = function(string $dir, int $totalFichiers) : void — appelée à CHAQUE
 *  dossier exploré pour donner de la vie pendant le scan (1 requête / fichier). */
function deploy_remote_files($conn, string $prefix = '', ?callable $onDir = null): array {
    static $total = 0;                       // compteur global (toute l'arbo)
    if ($prefix === '') { $total = 0; }      // nouvel arbre → remise à zéro
    $out = [];
    $items = @ftp_nlist($conn, '.');
    if ($items === false) { return $out; }
    foreach ($items as $item) {
        $name = trim(basename(str_replace('\\', '/', $item)));
        if ($name === '' || $name === '.' || $name === '..') { continue; }
        $rel = $prefix === '' ? $name : $prefix . '/' . $name;
        if (deploy_in_excluded_dir($rel)) { continue; }   // db, storage, _SANDBOX : pas listés du tout
        if (@ftp_chdir($conn, $name)) {          // dossier → récursion
            if ($onDir) { $onDir($rel . '/', $total); }
            $out += deploy_remote_files($conn, $rel, $onDir);
            @ftp_cdup($conn);
        } else {                                  // fichier
            $s = @ftp_size($conn, $name);
            $out[$rel] = $s === -1 ? false : $s;  // false = taille inconnue → re-transféré par sûreté
            $total++;
        }
    }
    return $out;
}

/** Crée le dossier distant (récursif) si besoin, chmod 755. */
function deploy_ensure_dir($conn, string $remoteRoot, string $dirRel, array &$madeDirs, string $chmodDir): void {
    if ($dirRel === '' || isset($madeDirs[$dirRel])) { return; }
    $parent = dirname($dirRel);
    if ($parent !== '.' && $parent !== '/') { deploy_ensure_dir($conn, $remoteRoot, $parent, $madeDirs, $chmodDir); }
    if (@ftp_chdir($conn, $remoteRoot . '/' . $dirRel)) { @ftp_chdir($conn, $remoteRoot); }
    else {
        @ftp_mkdir($conn, $remoteRoot . '/' . $dirRel);
        @ftp_site($conn, "CHMOD $chmodDir " . $remoteRoot . '/' . $dirRel);
        $madeDirs[$dirRel . ' (nouveau)'] = true;
    }
    $madeDirs[$dirRel] = true;
}

/** V0.9.967 : manifeste local des fichiers déployés (empreinte md5 de chaque fichier tel qu'envoyé),
 *  un par cible (hôte + dossier distant), non versionné. Sert à détecter un changement À TAILLE ÉGALE
 *  (la comparaison par taille seule ratait ces fichiers : V0.9.949, V0.9.958, V0.9.965). */
function deploy_manifest_file(array $cfg): string {
    return __DIR__ . '/manifest_' . substr(md5((string) $cfg['host'] . '|' . trim((string) $cfg['remote_root'], '/')), 0, 12) . '.json';
}
function deploy_manifest_load(array $cfg): array {
    $m = json_decode((string) @file_get_contents(deploy_manifest_file($cfg)), true);
    return is_array($m) ? $m : [];
}
function deploy_manifest_save(array $cfg, array $m): void {
    ksort($m);
    @file_put_contents(deploy_manifest_file($cfg), json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}
/** --seed : enregistre l'état local actuel comme « déjà en ligne » (à faire juste après un déploiement complet). */
function deploy_manifest_seed(array $cfg): int {
    $m = [];
    foreach (deploy_collect_local((string) $cfg['root']) as $rel => $info) { $m[$rel] = md5_file($cfg['root'] . '/' . $rel); }
    deploy_manifest_save($cfg, $m);
    return count($m);
}

/** Déroulé complet d'un déploiement. $log = function(string). Retourne le résumé. */
function deploy_run(array $cfg, array $opts, callable $log): array {
    $dry   = (bool) ($opts['dry_run'] ?? false);
    $force = (bool) ($opts['force'] ?? false);
    $prune = (bool) ($opts['prune'] ?? false);

    $ROOT = (string) $cfg['root'];                       // racine locale (fourni par l'appelant)
    $remoteRoot = '/' . trim((string) $cfg['remote_root'], '/');
    $chmodDir   = (string) ($cfg['chmod_dir']  ?? '755');
    $chmodFile  = (string) ($cfg['chmod_file'] ?? '644');

    $local = deploy_collect_local($ROOT);
    if (!count($local)) { throw new RuntimeException('Aucun fichier code à déployer (tout exclu ?).'); }

    $log('=== Déploiement vers ' . $cfg['host'] . ':' . $remoteRoot . ($dry ? ' (SIMULATION)' : '') . ' ===');

    $conn = deploy_connect($cfg);
    if (!@ftp_chdir($conn, $remoteRoot)) {
        ftp_close($conn);
        throw new RuntimeException("ÉCHEC : dossier distant absent ($remoteRoot)");
    }

    // V0.9.82 : page d'attente pendant le transfert — marqueur « _.attente » à la
    // racine distante ; header.php l'affiche en 503 (hors localhost). Posé ici,
    // supprimé en finally (même en cas d'erreur) pour ne jamais laisser le site bloqué.
    $markerUp = false;
    if (!$dry) {
        $tmp = fopen('php://temp', 'r+');
        fwrite($tmp, 'deploy in progress');
        rewind($tmp);
        if (@ftp_fput($conn, $remoteRoot . '/_.attente', $tmp, FTP_BINARY)) {
            $markerUp = true;
            $log('Page d attente activee (_.attente).');
        } else {
            $log('NOTE : page d attente non activee (droits FTP sur la racine ?) — le site reste visible pendant le transfert.');
        }
        fclose($tmp);
    }

    try {
    $log('Analyse des fichiers distants (peut prendre du temps : 1 requête par fichier)…');
    $remote = deploy_remote_files($conn, '', function (string $dir, int $total) use ($log): void {
        $log('  scan ' . $dir . ' (' . $total . ' fichier(s) vus)');
    });
    $log(count($remote) . ' fichier(s) distant(s), ' . count($local) . ' fichier(s) local(aux) à synchroniser.');

    $res = ['up' => 0, 'del' => 0, 'errors' => [], 'log' => []];
    $madeDirs = [];
    $manifest = deploy_manifest_load($cfg);
    if (!$manifest) { $log('NOTE : pas de manifeste local → comparaison par taille seule (lancer --seed après un déploiement complet).'); }

    // --- Transferts (taille + empreinte du manifeste ; --force force tout) ---
    foreach ($local as $rel => $info) {
        $rSize = $remote[$rel] ?? null;
        $hash = md5_file($ROOT . '/' . $rel);
        if (!$force && $rSize !== null && $rSize === $info['size'] && isset($manifest[$rel])) {
            if ($manifest[$rel] === $hash) { continue; }   // même taille, même contenu que le dernier envoi
            // même taille mais contenu modifié depuis le dernier envoi → transféré
        } elseif (!$force && $rSize !== null && $rSize === $info['size']) {
            // config/app.json : vérifié par le contenu même à taille égale —
            // changer de version (V0.9.85 → V0.9.88) ne change pas la longueur (piège classique).
            if ($rel !== 'config/app.json') { continue; }
            if (deploy_compare_content($conn, $remoteRoot . '/' . $rel, $ROOT . '/' . $rel) !== 'diff') { continue; }
        }

        $dirRel = str_replace('\\', '/', dirname($rel));
        if ($dirRel === '.') { $dirRel = ''; }
        deploy_ensure_dir($conn, $remoteRoot, $dirRel, $madeDirs, $chmodDir);

        $dest = $remoteRoot . '/' . $rel;
        $status = $rSize === null ? 'NOUVEAU' : ($rSize === false ? 'INCONNU' : 'MAJ');
        if ($dry) { $log("  [$status] $rel ({$info['size']} o)"); $res['up']++; continue; }

        $fh = @fopen($ROOT . '/' . $rel, 'rb');
        if ($fh && @ftp_fput($conn, $dest, $fh, FTP_BINARY)) {
            @ftp_site($conn, "CHMOD $chmodFile $dest");
            $log("[$status] $rel ({$info['size']} o)");
            $res['up']++;
            $manifest[$rel] = $hash;
        } else {
            $log("ERREUR transfert : $rel");
            $res['errors'][] = $rel;
        }
        if ($fh) { fclose($fh); }
    }

    // --prune : suppression serveur des fichiers code absents du code local
    if ($prune) {
        foreach (array_keys($remote) as $rel) {
            if (isset($local[$rel]) || deploy_excluded($rel, false) || deploy_in_excluded_dir($rel)) { continue; }
            if ($dry) { $log("  [SUPPRIMER] $rel"); $res['del']++; continue; }
            if (@ftp_delete($conn, $remoteRoot . '/' . $rel)) { $log("[SUPPRIME] $rel"); $res['del']++; unset($manifest[$rel]); }
            else { $log("ERREUR suppression : $rel"); $res['errors'][] = $rel; }
        }
    }
    } finally {
        if ($markerUp) {
            if (@ftp_delete($conn, $remoteRoot . '/_.attente')) {
                $log('Page d attente desactivee.');
            } else {
                $log('ERREUR : suppression du marqueur _.attente impossible — le site reste en page d attente (a supprimer a la main via FTP) !');
                $res['errors'][] = '_.attente';
            }
        }
    }

    ftp_close($conn);
    if (!$dry) { deploy_manifest_save($cfg, $manifest); }

    // --- Vérifications HTTP post-déploiement ---
    if (!$dry) {
        $urls = json_decode((string) @file_get_contents($ROOT . '/config/urls.json'), true) ?: [];
        $base = rtrim((string) ($urls['remote'] ?? '')) ?: ('http://' . $cfg['host'] . $remoteRoot);
        foreach (['database/iceanotes.sqlite' => false, '_SANDBOX/arbo.bat' => false, 'manifest.php' => true] as $p => $want200) {
            $ctx = stream_context_create(['http' => ['timeout' => 10, 'ignore_errors' => true]]);
            @file_get_contents($base . '/' . $p, false, $ctx);
            preg_match('~HTTP/\S+\s+(\d+)~i', implode('', $http_response_header ?? []), $mm);
            $code = (int) ($mm[1] ?? 0);
            $ok = $want200 ? $code === 200 : $code === 403;
            $log(($ok ? 'OK  ' : 'ATT ') . 'GET ' . $p . ' → HTTP ' . $code
               . ($ok ? '' : ($want200 ? ' (attendu 200)' : ' (attendu 403 : sécurité !)')));
        }
    }

    $log('=== Terminé : ' . $res['up'] . ' transfert(s)' . ($prune ? ', ' . $res['del'] . ' suppression(s)' : '')
       . ($res['errors'] ? ', ERREURS : ' . count($res['errors']) : '') . ' ===');
    return $res;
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

/** Empreintes d'un contenu : [brute, normalisée (fins de ligne CRLF → LF)]. */
function deploy_hashes(string $data): array {
    return [md5($data), md5(str_replace("\r\n", "\n", $data))];
}

/** Compare le contenu local / distant : 'same' | 'eol' (fins de ligne seulement) | 'diff' | 'error'. */
function deploy_compare_content($conn, string $remotePath, string $localPath): string {
    $r = deploy_remote_read($conn, $remotePath);
    $l = @file_get_contents($localPath);
    if ($r === null || $l === false) { return 'error'; }
    [$rh, $rn] = deploy_hashes($r);
    [$lh, $ln] = deploy_hashes($l);
    if ($rh === $lh) { return 'same'; }
    return $rn === $ln ? 'eol' : 'diff';
}
