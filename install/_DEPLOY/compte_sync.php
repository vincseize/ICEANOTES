<?php // /install/_DEPLOY/compte_sync.php
// SYNCHRO d'un compte DISTANT vers un compte LOCAL EXISTANT (même nom) — SENS UNIQUE.
// Aucun upload : jamais de ftp_put / ftp_fput / ftp_nb_put. Le distant est la référence.
//
// Usage (CLI, depuis la racine du projet) :
//   php install/_DEPLOY/compte_sync.php <nom> [--dry-run]
//
// Ce qui est remplacé en local par le contenu distant :
//   - base : rôles, itinéraires (+ liaisons, compteur), points, médias, langues de traduction,
//     véhicules, trajets, tokens QR, anciens itinéraires/points, abonnements/paiements
//     (seulement si tous les forfaits distants existent en local), champs du compte
//     (sauf id, nom, mot de passe) ;
//   - fichiers : storage/clients/<id>/ et websites/<slug>/data + uploads (contenu du site).
// Ce qui est GARDÉ en local : mot de passe du compte, jetons « se souvenir de moi »,
//   data/auth.json du site, et le CODE du site (admin.php, index.php, assets/, lang/...).
// Les id distants sont conservés quand ils sont libres en local (les liens site → cartes
// restent bons) ; sinon remappés, et les « routes » des data/*.json du site sont réécrites.
// Sauvegardes : db/sauv/avant-sync-<date>.sqlite + install/_DEPLOY/tmp/compte_sync/sauv-<date>/.

// Outil en ligne de commande uniquement (en plus du .htaccess qui bloque install/ côté web).
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require __DIR__ . '/ftp_lib.php';

// Helpers repris de compte_import.php (non incluable : il exécute sa CLI).
function ci_remote_tree($conn, string $dir, string $prefix = ''): array {
    $out = [];
    $items = @ftp_nlist($conn, $dir === '' ? '.' : $dir);
    if ($items === false) { return $out; }
    foreach ($items as $item) {
        $name = trim(basename(str_replace('\\', '/', $item)));
        if ($name === '' || $name === '.' || $name === '..') { continue; }
        $rel = $prefix === '' ? $name : $prefix . '/' . $name;
        $path = $dir === '' ? $name : $dir . '/' . $name;
        if (@ftp_chdir($conn, $path)) {
            @ftp_cdup($conn);
            $out += ci_remote_tree($conn, $path, $rel);
        } else {
            $s = @ftp_size($conn, $path);
            $out[$rel] = $s === -1 ? 0 : $s;
        }
    }
    return $out;
}
function ci_download_tree($conn, string $remoteBase, string $localBase, array $files): array {
    $nb = 0; $bytes = 0;
    if (!is_dir($localBase)) { mkdir($localBase, 0775, true); }
    foreach ($files as $rel => $size) {
        $local = $localBase . '/' . $rel;
        if (!is_dir(dirname($local))) { mkdir(dirname($local), 0775, true); }
        if (@ftp_get($conn, $local, $remoteBase . '/' . $rel, FTP_BINARY)) { $nb++; $bytes += (int) $size; }
        else { echo "  ⚠ échec téléchargement $rel\n"; }
    }
    return [$nb, $bytes];
}
function ci_columns(PDO $pdo, string $table): array {
    return array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
}
function ci_insert(PDO $dst, string $table, array $srcCols, array $row): int {
    $cols = array_values(array_intersect($srcCols, ci_columns($dst, $table)));
    $vals = array_map(static fn($c) => $row[$c] ?? null, $cols);
    $ph = rtrim(str_repeat('?,', count($cols)), ',');
    $dst->prepare("INSERT INTO $table (" . implode(',', $cols) . ") VALUES ($ph)")->execute($vals);
    return (int) $dst->lastInsertId();
}

$args = array_slice($argv, 1);
$dry = in_array('--dry-run', $args, true);
$who = null;
foreach ($args as $a) { if ($a !== '--dry-run') { $who = $a; break; } }
if ($who === null) { fwrite(STDERR, "Usage : php install/_DEPLOY/compte_sync.php <nom> [--dry-run]\n"); exit(1); }

function cs_log(string $m): void { echo $m, "\n"; }

function cs_tmp(string $sub = ''): string {
    $d = __DIR__ . '/tmp/compte_sync' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) { mkdir($d, 0770, true); }
    return $d;
}

function cs_rrmdir(string $d): void {
    if (!is_dir($d)) { return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
    rmdir($d);
}

/** Id libre ? Sinon prochain id. */
function cs_pick_id(PDO $dst, string $table, int $id): int {
    $st = $dst->prepare("SELECT COUNT(*) FROM $table WHERE id = ?");
    $st->execute([$id]);
    if ((int) $st->fetchColumn() === 0) { return $id; }
    return (int) $dst->query("SELECT COALESCE(MAX(id),0)+1 FROM $table")->fetchColumn();
}

/** Remappe récursivement les tableaux "routes" d'un JSON de site. */
function cs_remap_routes($v, array $map) {
    if (!is_array($v)) { return $v; }
    foreach ($v as $k => $x) {
        if ($k === 'routes' && is_array($x)) {
            $v[$k] = array_values(array_map(static fn($id) => $map[(int) $id] ?? (int) $id, $x));
        } else {
            $v[$k] = cs_remap_routes($x, $map);
        }
    }
    return $v;
}

try {
    $cfg = deploy_load_config();
    if (!isset($cfg['host'])) { throw new RuntimeException('config FTP absente (install/_DEPLOY/config.json)'); }
    $root = dirname(__DIR__, 2);
    $rroot = rtrim((string) $cfg['remote_root'], '/');
    $conn = deploy_connect($cfg);

    // 1. Base distante
    $srcPath = cs_tmp() . '/distant.sqlite';
    if (!@ftp_get($conn, $srcPath, $rroot . '/db/itinary.sqlite', FTP_BINARY)) {
        throw new RuntimeException('Téléchargement de la base distante impossible');
    }
    $src = new PDO('sqlite:' . $srcPath);
    $src->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $dst = new PDO('sqlite:' . $root . '/db/itinary.sqlite');
    $dst->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $find = static function (PDO $db, string $nom): ?array {
        $st = $db->prepare('SELECT * FROM users WHERE nom = ? COLLATE NOCASE');
        $st->execute([$nom]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    };
    $ru = $find($src, $who);
    $lu = $find($dst, $who);
    if (!$ru) { throw new RuntimeException("Compte « $who » introuvable sur le distant."); }
    if (!$lu) { throw new RuntimeException("Compte « $who » introuvable en local (utiliser compte_import.php)."); }
    $R = (int) $ru['id'];
    $L = (int) $lu['id'];
    cs_log("Compte : distant #$R → local #$L « {$lu['nom']} »" . ($dry ? '  [DRY-RUN : rien ne sera écrit]' : ''));

    $cnt = static function (PDO $db, int $uid): string {
        $q = static function (string $sql) use ($db, $uid): int { $s = $db->prepare($sql); $s->execute([$uid]); return (int) $s->fetchColumn(); };
        return sprintf('routes=%d points=%d médias=%d tokens=%d abonnements=%d',
            $q('SELECT COUNT(*) FROM routes WHERE user_id=?'), $q('SELECT COUNT(*) FROM map_points WHERE user_id=?'),
            $q('SELECT COUNT(*) FROM client_media WHERE user_id=?'), $q('SELECT COUNT(*) FROM public_map_tokens WHERE user_id=?'),
            $q('SELECT COUNT(*) FROM subscriptions WHERE user_id=?'));
    };
    cs_log('  distant : ' . $cnt($src, $R));
    cs_log('  local   : ' . $cnt($dst, $L));

    // Site
    $st = $src->prepare('SELECT slug FROM client_sites WHERE user_id = ?'); $st->execute([$R]);
    $rSlug = (string) ($st->fetchColumn() ?: '');
    $st = $dst->prepare('SELECT slug FROM client_sites WHERE user_id = ?'); $st->execute([$L]);
    $lSlug = (string) ($st->fetchColumn() ?: '');
    cs_log('  site    : distant « ' . ($rSlug ?: '-') . ' » / local « ' . ($lSlug ?: '-') . ' »');

    // Forfaits : abonnements synchronisés seulement si tous appariés
    $localPlans = [];
    foreach ($dst->query('SELECT id, code FROM plans') as $p) { $localPlans[strtolower((string) $p['code'])] = (int) $p['id']; }
    $subs = [];
    $subsOk = true;
    $st = $src->prepare('SELECT s.*, p.code AS _code FROM subscriptions s LEFT JOIN plans p ON p.id = s.plan_id WHERE s.user_id = ? ORDER BY s.id');
    $st->execute([$R]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
        $code = strtolower((string) $s['_code']);
        if (!isset($localPlans[$code])) { $subsOk = false; cs_log("  ⚠ forfait distant « $code » absent en local → abonnements locaux gardés"); }
        $subs[] = $s;
    }

    // Fichiers distants (listes)
    $storeTree = ci_remote_tree($conn, "$rroot/storage/clients/$R", '');
    cs_log('  stockage distant : ' . count($storeTree) . ' fichier(s)');
    $siteTrees = [];
    if ($rSlug !== '') {
        foreach (['data', 'uploads'] as $sub) {
            $siteTrees[$sub] = ci_remote_tree($conn, "$rroot/websites/$rSlug/$sub", '');
            cs_log("  site distant $sub/ : " . count($siteTrees[$sub]) . ' fichier(s)');
        }
    }
    if ($dry) { cs_log("\nDRY-RUN terminé : rien n'a été modifié."); exit(0); }

    // 2. Sauvegardes
    $stamp = date('Ymd-His');
    if (!is_dir($root . '/db/sauv')) { mkdir($root . '/db/sauv', 0770, true); }
    $bak = $root . "/db/sauv/avant-sync-$stamp.sqlite";
    copy($root . '/db/itinary.sqlite', $bak);
    cs_log("\nSauvegarde base locale : $bak");
    $fbak = cs_tmp("sauv-$stamp");

    // 3. Téléchargements vers un dossier temporaire
    $dl = cs_tmp("dl-$stamp");
    [$n, $b] = ci_download_tree($conn, "$rroot/storage/clients/$R", "$dl/storage", $storeTree);
    cs_log(sprintf('Stockage : %d/%d fichier(s), %.1f Mo', $n, count($storeTree), $b / 1048576));
    if ($n !== count($storeTree)) { throw new RuntimeException('Téléchargement incomplet du stockage — rien n\'a été modifié.'); }
    foreach ($siteTrees as $sub => $tree) {
        [$n] = ci_download_tree($conn, "$rroot/websites/$rSlug/$sub", "$dl/site/$sub", $tree);
        cs_log("Site $sub/ : $n/" . count($tree) . ' fichier(s)');
        if ($n !== count($tree)) { throw new RuntimeException("Téléchargement incomplet du site ($sub) — rien n'a été modifié."); }
    }
    ftp_close($conn);

    // 4. Base : remplacement transactionnel
    $cols = static fn(string $t) => ci_columns($src, $t);
    $dst->beginTransaction();
    try {
        // champs du compte (sauf id, nom, password)
        $common = array_diff(array_intersect(array_keys($ru), ci_columns($dst, 'users')), ['id', 'nom', 'password']);
        $set = implode(',', array_map(static fn($c) => "$c = ?", $common));
        $vals = array_map(static fn($c) => $ru[$c], array_values($common));
        $vals[] = $L;
        $dst->prepare("UPDATE users SET $set WHERE id = ?")->execute($vals);

        // purge locale
        $dst->prepare('DELETE FROM route_points WHERE route_id IN (SELECT id FROM routes WHERE user_id = ?)')->execute([$L]);
        $dst->prepare('DELETE FROM points WHERE itinerary_id IN (SELECT id FROM itineraries WHERE user_id = ?)')->execute([$L]);
        foreach (['user_roles', 'trips', 'vehicles', 'client_media', 'map_points', 'routes', 'route_counters',
                  'itineraries', 'client_translate_langs', 'public_map_tokens'] as $t) {
            $dst->prepare("DELETE FROM $t WHERE user_id = ?")->execute([$L]);
        }

        foreach ($src->query("SELECT * FROM user_roles WHERE user_id = $R") as $r) {
            $r['user_id'] = $L; ci_insert($dst, 'user_roles', $cols('user_roles'), $r);
        }
        $mapRoute = [];
        foreach ($src->query("SELECT * FROM routes WHERE user_id = $R ORDER BY id") as $r) {
            $old = (int) $r['id']; $r['id'] = cs_pick_id($dst, 'routes', $old); $r['user_id'] = $L;
            ci_insert($dst, 'routes', $cols('routes'), $r); $mapRoute[$old] = (int) $r['id'];
        }
        foreach ($src->query("SELECT * FROM route_counters WHERE user_id = $R") as $r) {
            $r['user_id'] = $L; ci_insert($dst, 'route_counters', $cols('route_counters'), $r);
        }
        $mapPt = [];
        foreach ($src->query("SELECT * FROM map_points WHERE user_id = $R ORDER BY id") as $r) {
            $old = (int) $r['id']; $r['id'] = cs_pick_id($dst, 'map_points', $old); $r['user_id'] = $L;
            ci_insert($dst, 'map_points', $cols('map_points'), $r); $mapPt[$old] = (int) $r['id'];
        }
        $nRp = 0;
        foreach ($src->query('SELECT * FROM route_points') as $r) {
            if (isset($mapRoute[(int) $r['route_id']], $mapPt[(int) $r['point_id']])) {
                $r['route_id'] = $mapRoute[(int) $r['route_id']]; $r['point_id'] = $mapPt[(int) $r['point_id']];
                ci_insert($dst, 'route_points', $cols('route_points'), $r); $nRp++;
            }
        }
        $mapItin = []; $mapOldPt = [];
        foreach ($src->query("SELECT * FROM itineraries WHERE user_id = $R") as $r) {
            $old = (int) $r['id']; $r['id'] = cs_pick_id($dst, 'itineraries', $old); $r['user_id'] = $L;
            ci_insert($dst, 'itineraries', $cols('itineraries'), $r); $mapItin[$old] = (int) $r['id'];
        }
        foreach ($src->query('SELECT * FROM points') as $r) {
            if (!isset($mapItin[(int) $r['itinerary_id']])) { continue; }
            $old = (int) $r['id']; $r['id'] = cs_pick_id($dst, 'points', $old);
            $r['itinerary_id'] = $mapItin[(int) $r['itinerary_id']];
            ci_insert($dst, 'points', $cols('points'), $r); $mapOldPt[$old] = (int) $r['id'];
        }
        $nMed = 0;
        foreach ($src->query("SELECT * FROM client_media WHERE user_id = $R ORDER BY id") as $r) {
            $pid = $r['point_id'];
            if ($pid !== null && (int) $pid !== 0) {
                if (isset($mapPt[(int) $pid])) { $r['point_id'] = $mapPt[(int) $pid]; }
                elseif (isset($mapOldPt[(int) $pid])) { $r['point_id'] = $mapOldPt[(int) $pid]; }
                else { continue; }
            }
            $r['id'] = cs_pick_id($dst, 'client_media', (int) $r['id']); $r['user_id'] = $L;
            ci_insert($dst, 'client_media', $cols('client_media'), $r); $nMed++;
        }
        foreach ($src->query("SELECT * FROM client_translate_langs WHERE user_id = $R") as $r) {
            $r['user_id'] = $L; ci_insert($dst, 'client_translate_langs', $cols('client_translate_langs'), $r);
        }
        $mapVeh = [];
        foreach ($src->query("SELECT * FROM vehicles WHERE user_id = $R") as $r) {
            $old = (int) $r['id']; $r['id'] = cs_pick_id($dst, 'vehicles', $old); $r['user_id'] = $L;
            ci_insert($dst, 'vehicles', $cols('vehicles'), $r); $mapVeh[$old] = (int) $r['id'];
        }
        $nTrips = 0;
        foreach ($src->query("SELECT * FROM trips WHERE user_id = $R") as $r) {
            if (!isset($mapRoute[(int) $r['route_id']])) { continue; }
            if (isset($r['id'])) { $r['id'] = cs_pick_id($dst, 'trips', (int) $r['id']); }
            $r['user_id'] = $L; $r['route_id'] = $mapRoute[(int) $r['route_id']];
            if (isset($mapVeh[(int) $r['vehicle_id']])) { $r['vehicle_id'] = $mapVeh[(int) $r['vehicle_id']]; }
            ci_insert($dst, 'trips', $cols('trips'), $r); $nTrips++;
        }
        $nTok = 0;
        foreach ($src->query("SELECT * FROM public_map_tokens WHERE user_id = $R") as $r) {
            $c = $dst->prepare('SELECT COUNT(*) FROM public_map_tokens WHERE token = ?'); $c->execute([(string) $r['token']]);
            if ((int) $c->fetchColumn() > 0) { continue; }
            $r['user_id'] = $L; ci_insert($dst, 'public_map_tokens', $cols('public_map_tokens'), $r); $nTok++;
        }
        $nSub = 0; $nPay = 0;
        if ($subsOk) {
            $dst->prepare('DELETE FROM payments WHERE subscription_id IN (SELECT id FROM subscriptions WHERE user_id = ?)')->execute([$L]);
            $dst->prepare('DELETE FROM subscriptions WHERE user_id = ?')->execute([$L]);
            $mapSub = [];
            foreach ($subs as $s) {
                $old = (int) $s['id'];
                $s['plan_id'] = $localPlans[strtolower((string) $s['_code'])]; unset($s['_code']);
                $s['id'] = cs_pick_id($dst, 'subscriptions', $old); $s['user_id'] = $L; $s['client_nom'] = $lu['nom'];
                ci_insert($dst, 'subscriptions', $cols('subscriptions'), $s); $mapSub[$old] = (int) $s['id']; $nSub++;
            }
            foreach ($src->query('SELECT * FROM payments') as $p) {
                if (!isset($mapSub[(int) $p['subscription_id']])) { continue; }
                $p['subscription_id'] = $mapSub[(int) $p['subscription_id']];
                $p['id'] = cs_pick_id($dst, 'payments', (int) $p['id']);
                ci_insert($dst, 'payments', $cols('payments'), $p); $nPay++;
            }
        }
        $dst->commit();
    } catch (Throwable $e) {
        $dst->rollBack();
        throw $e;
    }

    // 5. Fichiers : sauvegarde du local puis mise en place du distant
    $store = $root . "/storage/clients/$L";
    if (is_dir($store)) { rename($store, "$fbak/storage_clients_$L"); }
    rename("$dl/storage", $store);
    $remapped = array_filter($mapRoute, static fn($n, $o) => $n !== $o, ARRAY_FILTER_USE_BOTH);
    if ($rSlug !== '' && $lSlug !== '') {
        $site = $root . "/websites/$lSlug";
        foreach (['data', 'uploads'] as $sub) {
            if (!is_dir("$dl/site/$sub")) { continue; }
            if (is_dir("$site/$sub")) { rename("$site/$sub", "$fbak/site_$sub"); }
            rename("$dl/site/$sub", "$site/$sub");
        }
        // auth.json local conservé
        if (is_file("$fbak/site_data/auth.json")) { copy("$fbak/site_data/auth.json", "$site/data/auth.json"); }
        if ($remapped) {
            foreach (glob("$site/data/*.json") as $f) {
                $j = json_decode((string) file_get_contents($f), true);
                if (!is_array($j)) { continue; }
                file_put_contents($f, json_encode(cs_remap_routes($j, $mapRoute), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
            cs_log('Ids d\'itinéraires remappés dans data/*.json du site : ' . json_encode($remapped));
        }
    }
    cs_rrmdir($dl);

    cs_log("\n=== Synchro terminée ===");
    cs_log('  local maintenant : ' . $cnt($dst, $L) . "  (liaisons=$nRp trajets=$nTrips)");
    cs_log('  abonnements : ' . ($subsOk ? "$nSub synchronisé(s), $nPay paiement(s)" : 'locaux gardés'));
    cs_log("  anciens fichiers locaux sauvegardés : $fbak");
    cs_log('  mot de passe local, jetons de connexion et auth.json du site : conservés.');
    cs_log('  Sens unique respecté : RIEN n\'a été envoyé vers le serveur.');
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERREUR : ' . $e->getMessage() . "\n");
    exit(1);
}
