<?php // /install/_DEPLOY/compte_import.php
// RÉCUPÉRATION d'un compte DISTANT vers LOCAL — SENS UNIQUE (jamais l'inverse).
// Cet outil ne fait AUCUN upload : il n'appelle jamais ftp_put / ftp_fput / ftp_nb_put.
// Il télécharge la base distante (db/itinary.sqlite) + le stockage du compte
// (storage/clients/<id>/, websites/<slug>/), puis l'importe en local avec remappage des id.
//
// Usage (CLI, depuis la racine du projet) :
//   php install/_DEPLOY/compte_import.php list
//   php install/_DEPLOY/compte_import.php import <id|nom> [--as <nouveau_nom>]
//        [--sans-medias] [--sans-site] [--sans-facturation]
//
// Sécurités :
//  - sauvegarde de la base locale AVANT toute écriture (db/sauv/avant-import-<date>.sqlite) ;
//  - si un compte local porte déjà le même nom → refus (utiliser --as pour renommer) ;
//  - import transactionnel : tout ou rien (seuls les fichiers médias peuvent rester
//    orphelins si l'import échoue après téléchargement — ils sont signalés) ;
//  - identifiants FTP : install/_DEPLOY/config.json (comme le déploiement).

require __DIR__ . '/ftp_lib.php';

const REMOTE_DB = 'db/itinary.sqlite';

/** Racine locale du projet (le dossier au-dessus de install/). */
function ci_local_root(): string {
    return dirname(__DIR__, 2);
}

/** Dossier temporaire de l'outil (jamais déployé : _DEPLOY est exclu). */
function ci_tmp_dir(): string {
    $dir = __DIR__ . '/tmp/compte_import';
    if (!is_dir($dir)) { mkdir($dir, 0770, true); }
    return $dir;
}

function ci_log(string $msg): void {
    echo $msg, "\n";
}

/** Liste récursive des fichiers distants sous $dir (cwd = racine distante) → [rel => taille]. */
function ci_remote_tree($conn, string $dir, string $prefix = ''): array {
    $out = [];
    $items = @ftp_nlist($conn, $dir === '' ? '.' : $dir);
    if ($items === false) { return $out; }
    foreach ($items as $item) {
        $name = trim(basename(str_replace('\\', '/', $item)));
        if ($name === '' || $name === '.' || $name === '..') { continue; }
        $rel = $prefix === '' ? $name : $prefix . '/' . $name;
        if (@ftp_chdir($conn, $dir === '' ? $name : $dir . '/' . $name)) {
            @ftp_cdup($conn);
            $out += ci_remote_tree($conn, $dir === '' ? $name : $dir . '/' . $name, $rel);
        } else {
            $s = @ftp_size($conn, ($dir === '' ? '' : $dir . '/') . $name);
            $out[$rel] = $s === -1 ? 0 : $s;
        }
    }
    return $out;
}

/** Télécharge un arbre distant vers $localBase. Retourne [nb, octets]. */
function ci_download_tree($conn, string $remoteBase, string $localBase, array $files): array {
    $nb = 0; $bytes = 0;
    foreach ($files as $rel => $size) {
        $local = $localBase . '/' . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $dir = dirname($local);
        if (!is_dir($dir)) { mkdir($dir, 0775, true); }
        if (@ftp_get($conn, $local, $remoteBase . '/' . $rel, FTP_BINARY)) {
            $nb++; $bytes += (int) $size;
        } else {
            ci_log("  ⚠ échec téléchargement $rel");
        }
    }
    return [$nb, $bytes];
}

/** Colonnes réellement présentes dans une table. */
function ci_columns(PDO $pdo, string $table): array {
    return array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name');
}

/** Insertion tolérante : n'insère que les colonnes communes aux deux bases. Retourne new id. */
function ci_insert(PDO $dst, string $table, array $srcCols, array $row): int {
    $common = array_intersect($srcCols, ci_columns($dst, $table));
    $cols = array_values($common);
    $vals = [];
    foreach ($cols as $c) { $vals[] = $row[$c]; }
    $ph = rtrim(str_repeat('?,', count($cols)), ',');
    $st = $dst->prepare("INSERT INTO $table (" . implode(',', $cols) . ") VALUES ($ph)");
    $st->execute($vals);
    return (int) $dst->lastInsertId();
}

/** Racine distante absolue (le FTP démarre dans le homedir, pas forcément la racine du site). */
function ci_remote_root(array $cfg): string {
    return rtrim((string) $cfg['remote_root'], '/');
}

/** Télécharge la base distante et retourne le chemin local. */
function ci_fetch_db($conn, array $cfg): string {
    $local = ci_tmp_dir() . '/distant.sqlite';
    $remote = ci_remote_root($cfg) . '/' . REMOTE_DB;
    if (!@ftp_get($conn, $local, $remote, FTP_BINARY)) {
        throw new RuntimeException("Téléchargement impossible : $remote");
    }
    return $local;
}

/** Comptages par compte pour « list ». */
function ci_counts(PDO $db, int $uid): array {
    $q = function (string $sql) use ($db, $uid): int {
        $st = $db->prepare($sql); $st->execute([$uid]); return (int) $st->fetchColumn();
    };
    return ['routes' => $q('SELECT COUNT(*) FROM routes WHERE user_id = ?'),
            'points' => $q('SELECT COUNT(*) FROM map_points WHERE user_id = ?'),
            'medias' => $q('SELECT COUNT(*) FROM client_media WHERE user_id = ?')];
}

function ci_cmd_list(array $cfg): int {
    $conn = deploy_connect($cfg);
    $dbPath = ci_fetch_db($conn, $cfg);
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    ci_log("Comptes sur le serveur distant (" . REMOTE_DB . ") :\n");
    printf("  %-4s %-24s %-28s %-14s %s\n", 'id', 'nom', 'dernière activ.', 'roles', 'routes/points/medias');
    foreach ($db->query('SELECT id, nom, last_seen FROM users ORDER BY id') as $u) {
        $st = $db->prepare('SELECT role FROM user_roles WHERE user_id = ?');
        $st->execute([(int) $u['id']]);
        $roles = implode(',', array_column($st->fetchAll(PDO::FETCH_ASSOC), 'role')) ?: '-';
        $seen = (int) ($u['last_seen'] ?? 0);
        $seenTxt = $seen > 0 ? date('Y-m-d', $seen) : '-';
        $c = ci_counts($db, (int) $u['id']);
        printf("  %-4d %-24s %-28s %-14s %d/%d/%d\n",
            (int) $u['id'], (string) $u['nom'], $seenTxt, $roles,
            $c['routes'], $c['points'], $c['medias']);
    }
    ci_log("\nImport : php install/_DEPLOY/compte_import.php import <id|nom> [--as <nouveau_nom>]");
    return 0;
}

function ci_cmd_import(array $cfg, string $who, array $opts): int {
    $root = ci_local_root();
    $conn = deploy_connect($cfg);

    // 1. Base distante → copie temporaire
    $remotePath = ci_fetch_db($conn, $cfg);
    $src = new PDO('sqlite:' . $remotePath);
    $src->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 2. Compte source (id numérique ou nom exact)
    if (ctype_digit($who)) {
        $st = $src->prepare('SELECT * FROM users WHERE id = ?');
        $st->execute([(int) $who]);
    } else {
        $st = $src->prepare('SELECT * FROM users WHERE nom = ? COLLATE NOCASE');
        $st->execute([$who]);
    }
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) === 0) { throw new RuntimeException("Compte « $who » introuvable sur le distant."); }
    if (count($rows) > 1) { throw new RuntimeException("« $who » est ambigu (id + nom) — utiliser l'id numérique."); }
    $ru = $rows[0];
    $srcUid = (int) $ru['id'];
    $srcNom = (string) $ru['nom'];
    $newNom = $opts['as'] ?? $srcNom;
    ci_log("Compte distant : #$srcUid « $srcNom » → local « $newNom »");

    // 3. Base locale + garde-fous
    $dst = new PDO('sqlite:' . $root . '/db/itinary.sqlite');
    $dst->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $chk = $dst->prepare('SELECT id FROM users WHERE nom = ? COLLATE NOCASE');
    $chk->execute([$newNom]);
    if ($chk->fetchColumn()) {
        throw new RuntimeException("Un compte local s'appelle déjà « $newNom » — relancer avec --as <autre_nom>.");
    }

    // 4. Sauvegarde locale AVANT écriture
    if (!is_dir($root . '/db/sauv')) { mkdir($root . '/db/sauv', 0770, true); }
    $bak = $root . '/db/sauv/avant-import-' . date('Ymd-His') . '.sqlite';
    copy($root . '/db/itinary.sqlite', $bak);
    ci_log("Sauvegarde locale : $bak");

    // 5. Fichiers du compte : storage/clients/<id>/ (+ websites/<slug>/)
    $filesNb = 0; $filesBytes = 0;
    if (!$opts['sans-medias']) {
        $base = ci_remote_root($cfg) . "/storage/clients/$srcUid";
        $tree = ci_remote_tree($conn, $base, '');
        if ($tree) {
            ci_log('Stockage du compte : ' . count($tree) . " fichier(s)…");
            [$filesNb, $filesBytes] = ci_download_tree($conn, $base,
                $root . '/storage/clients/' . 'TMPIMPORT', $tree);
            ci_log(sprintf('  %d fichier(s), %.1f Mo téléchargés', $filesNb, $filesBytes / 1048576));
        } else {
            ci_log('Aucun fichier de stockage distant pour ce compte.');
        }
    }

    $sites = $src->prepare('SELECT * FROM client_sites WHERE user_id = ?');
    $sites->execute([$srcUid]);
    $srcSite = $sites->fetch(PDO::FETCH_ASSOC) ?: null;
    $siteSlug = null;
    if ($srcSite && !$opts['sans-site']) {
        $siteSlug = (string) $srcSite['slug'];
        if (is_dir($root . '/websites/' . $siteSlug)) {
            ci_log("⚠ un site local utilise déjà le slug $siteSlug — fichiers non téléchargés (données du site importées quand même).");
            $siteSlug = null;
        } else {
            $base = ci_remote_root($cfg) . "/websites/$siteSlug";
            $tree = ci_remote_tree($conn, $base, '');
            [$n, $b] = ci_download_tree($conn, $base, $root . '/websites/TMPIMPORT', $tree);
            ci_log("Site web ($siteSlug) : $n fichier(s) téléchargés.");
        }
    }

    // 6. Import transactionnel avec remappage des id
    try {
        $dst->beginTransaction();
        $newUid = (int) $dst->query('SELECT COALESCE(MAX(id),0)+1 FROM users')->fetchColumn();

        // users
        $ru['id'] = $newUid; $ru['nom'] = $newNom;
        ci_insert($dst, 'users', ci_columns($src, 'users'), $ru);

        // user_roles
        foreach ($src->query('SELECT * FROM user_roles WHERE user_id = ' . $srcUid) as $r) {
            $r['user_id'] = $newUid; ci_insert($dst, 'user_roles', ci_columns($src, 'user_roles'), $r);
        }

        // routes (id remappé) + route_counters
        $mapRoute = []; $maxNum = 0;
        foreach ($src->query('SELECT * FROM routes WHERE user_id = ' . $srcUid . ' ORDER BY id') as $r) {
            $old = (int) $r['id'];
            $new = (int) $dst->query('SELECT COALESCE(MAX(id),0)+1 FROM routes')->fetchColumn();
            $r['id'] = $new; $r['user_id'] = $newUid;
            ci_insert($dst, 'routes', ci_columns($src, 'routes'), $r);
            $mapRoute[$old] = $new;
            $maxNum = max($maxNum, (int) ($r['card_num'] ?? 0));
        }
        if ($mapRoute) {
            $dst->prepare('INSERT OR REPLACE INTO route_counters (user_id, max_num) VALUES (?,?)')
                ->execute([$newUid, $maxNum]);
        }

        // itineraries + points (ancien modèle, copié s'il existe)
        $mapItin = [];
        foreach ($src->query('SELECT * FROM itineraries WHERE user_id = ' . $srcUid) as $r) {
            $old = (int) $r['id'];
            $r['id'] = (int) $dst->query('SELECT COALESCE(MAX(id),0)+1 FROM itineraries')->fetchColumn();
            $r['user_id'] = $newUid;
            ci_insert($dst, 'itineraries', ci_columns($src, 'itineraries'), $r);
            $mapItin[$old] = (int) $r['id'];
        }
        $mapPoint = []; $mapPt = [];
        foreach ($src->query('SELECT * FROM points') as $r) {
            if (!isset($mapItin[(int) $r['itinerary_id']])) { continue; }
            $old = (int) $r['id'];
            $r['id'] = (int) $dst->query('SELECT COALESCE(MAX(id),0)+1 FROM points')->fetchColumn();
            $r['itinerary_id'] = $mapItin[(int) $r['itinerary_id']];
            ci_insert($dst, 'points', ci_columns($src, 'points'), $r);
            $mapPoint[$old] = (int) $r['id'];
        }

        // map_points (id remappé — référencés par route_points et client_media)
        foreach ($src->query('SELECT * FROM map_points WHERE user_id = ' . $srcUid . ' ORDER BY id') as $r) {
            $old = (int) $r['id'];
            $r['id'] = (int) $dst->query('SELECT COALESCE(MAX(id),0)+1 FROM map_points')->fetchColumn();
            $r['user_id'] = $newUid;
            ci_insert($dst, 'map_points', ci_columns($src, 'map_points'), $r);
            $mapPt[$old] = (int) $r['id'];
        }

        // route_points
        $nRp = 0;
        foreach ($src->query('SELECT * FROM route_points') as $r) {
            $rid = (int) $r['route_id'];
            $pid = (int) $r['point_id'];
            if (isset($mapRoute[$rid]) && isset($mapPt[$pid])) {
                $r['route_id'] = $mapRoute[$rid]; $r['point_id'] = $mapPt[$pid];
                ci_insert($dst, 'route_points', ci_columns($src, 'route_points'), $r);
                $nRp++;
            }
        }

        // client_media (id remappé)
        $nMed = 0;
        foreach ($src->query('SELECT * FROM client_media WHERE user_id = ' . $srcUid) as $r) {
            if (isset($r['point_id']) && $r['point_id'] !== null && isset($mapPt[(int) $r['point_id']])) {
                $r['point_id'] = $mapPt[(int) $r['point_id']];
            } elseif (isset($r['point_id']) && $r['point_id'] !== null && isset($mapPoint[(int) $r['point_id']])) {
                $r['point_id'] = $mapPoint[(int) $r['point_id']];
            } elseif (isset($r['point_id']) && $r['point_id'] !== null && $r['point_id'] != 0) {
                continue;   // média rattaché à un point absent → ignoré
            }
            $r['id'] = (int) $dst->query('SELECT COALESCE(MAX(id),0)+1 FROM client_media')->fetchColumn();
            $r['user_id'] = $newUid;
            ci_insert($dst, 'client_media', ci_columns($src, 'client_media'), $r);
            $nMed++;
        }

        // client_translate_langs
        foreach ($src->query('SELECT * FROM client_translate_langs WHERE user_id = ' . $srcUid) as $r) {
            $r['user_id'] = $newUid; ci_insert($dst, 'client_translate_langs', ci_columns($src, 'client_translate_langs'), $r);
        }

        // client_sites (slug unique → suffixé si collision)
        if ($srcSite) {
            $slug = (string) $srcSite['slug'];
            $c = $dst->prepare('SELECT COUNT(*) FROM client_sites WHERE slug = ?');
            $c->execute([$slug]);
            if ((int) $c->fetchColumn() > 0) {
                $slug .= '_import';
                $srcSite['slug'] = $slug;
                ci_log("Slug local déjà pris → site importé sous « $slug » (renomme les dossiers si besoin).");
            }
            $srcSite['user_id'] = $newUid;
            ci_insert($dst, 'client_sites', ci_columns($src, 'client_sites'), $srcSite);
        }

        // vehicles + trips
        $mapVeh = [];
        foreach ($src->query('SELECT * FROM vehicles WHERE user_id = ' . $srcUid) as $r) {
            $old = (int) $r['id'];
            $r['id'] = (int) $dst->query('SELECT COALESCE(MAX(id),0)+1 FROM vehicles')->fetchColumn();
            $r['user_id'] = $newUid;
            ci_insert($dst, 'vehicles', ci_columns($src, 'vehicles'), $r);
            $mapVeh[$old] = (int) $r['id'];
        }
        $nTrips = 0;
        foreach ($src->query('SELECT * FROM trips WHERE user_id = ' . $srcUid) as $r) {
            $rid = (int) $r['route_id'];
            if (!isset($mapRoute[$rid])) { continue; }
            $r['user_id'] = $newUid;
            $r['route_id'] = $mapRoute[$rid];
            if (isset($mapVeh[(int) $r['vehicle_id']])) { $r['vehicle_id'] = $mapVeh[(int) $r['vehicle_id']]; }
            ci_insert($dst, 'trips', ci_columns($src, 'trips'), $r);
            $nTrips++;
        }

        // subscriptions + payments (plan apparié par code ; ignorés si code absent)
        $nSub = 0; $nSkip = 0;
        $localPlans = [];
        foreach ($dst->query('SELECT id, code FROM plans') as $p) { $localPlans[strtolower((string) $p['code'])] = (int) $p['id']; }
        $mapSub = [];
        foreach ($src->query('SELECT * FROM subscriptions WHERE user_id = ' . $srcUid . ' ORDER BY id') as $r) {
            if ($opts['sans-facturation']) { $nSkip++; continue; }
            $p = $src->prepare('SELECT code FROM plans WHERE id = ?');
            $p->execute([(int) $r['plan_id']]);
            $code = strtolower((string) ($p->fetchColumn() ?: ''));
            if ($code === '' || !isset($localPlans[$code])) { $nSkip++; continue; }
            $r['user_id'] = $newUid; $r['client_nom'] = $newNom; $r['plan_id'] = $localPlans[$code];
            $old = (int) $r['id'];
            $new = ci_insert($dst, 'subscriptions', ci_columns($src, 'subscriptions'), $r);
            $mapSub[$old] = $new;
            $nSub++;
        }
        $nPay = 0;
        foreach ($src->query('SELECT * FROM payments') as $r) {
            $sid = (int) $r['subscription_id'];
            if (!isset($mapSub[$sid])) { continue; }
            $r['subscription_id'] = $mapSub[$sid];
            ci_insert($dst, 'payments', ci_columns($src, 'payments'), $r);
            $nPay++;
        }

        // public_map_tokens (QR codes du compte — mêmes liens en local)
        $nTok = 0;
        foreach ($src->query('SELECT * FROM public_map_tokens WHERE user_id = ' . $srcUid) as $r) {
            $c = $dst->prepare('SELECT COUNT(*) FROM public_map_tokens WHERE token = ?');
            $c->execute([(string) $r['token']]);
            if ((int) $c->fetchColumn() > 0) { continue; }
            $r['user_id'] = $newUid;
            ci_insert($dst, 'public_map_tokens', ci_columns($src, 'public_map_tokens'), $r);
            $nTok++;
        }

        $dst->commit();
    } catch (Throwable $e) {
        $dst->rollBack();
        if ($filesNb > 0) {
            ci_log('⚠ Fichiers déjà téléchargés vers storage/clients/TMPIMPORT — import annulé, tu peux supprimer ce dossier.');
        }
        throw $e;
    }

    // 7. Les fichiers ne prennent leur place qu'une fois l'import commité
    if (!$opts['sans-medias'] && is_dir($root . '/storage/clients/TMPIMPORT')) {
        if (is_dir($root . '/storage/clients/' . $newUid)) {
            ci_log("⚠ storage/clients/$newUid existe déjà localement — fichiers laissés dans storage/clients/TMPIMPORT (à fusionner à la main).");
        } else {
            rename($root . '/storage/clients/TMPIMPORT', $root . '/storage/clients/' . $newUid);
        }
    }
    if ($siteSlug !== null && is_dir($root . '/websites/TMPIMPORT')) {
        if (!is_dir($root . '/websites/' . $siteSlug)) {
            rename($root . '/websites/TMPIMPORT', $root . '/websites/' . $siteSlug);
        }
    }

    ci_log("\n=== Import terminé ===");
    ci_log("Compte local : #$newUid « $newNom » (id distant #$srcUid)");
    ci_log("routes=" . count($mapRoute) . "  points=" . count($mapPt) . "  liaisons route_points=$nRp  medias=$nMed  trips=$nTrips");
    ci_log("abonnements=$nSub" . ($nSkip ? " (IGNORÉS : $nSkip — forfait inconnu en local)" : '') . "  paiements=$nPay  tokens QR=$nTok");
    ci_log("Mot de passe : inchangé (hash copié) — connexion locale avec le mot de passe distant.");
    ci_log("Sens unique respecté : RIEN n'a été envoyé vers le serveur.");
    return 0;
}

// ---------------------------------------------------------------- CLI
$opts = ['as' => null, 'sans-medias' => false, 'sans-site' => false, 'sans-facturation' => false];
$args = array_slice($argv, 1);
$cmd = array_shift($args);
for ($i = 0; $i < count($args); $i++) {
    $a = $args[$i];
    if ($a === '--sans-medias') { $opts['sans-medias'] = true; }
    elseif ($a === '--sans-site') { $opts['sans-site'] = true; }
    elseif ($a === '--sans-facturation') { $opts['sans-facturation'] = true; }
    elseif ($a === '--as') { $opts['as'] = (string) ($args[++$i] ?? ''); }
    elseif (str_starts_with($a, '--as=')) { $opts['as'] = substr($a, 5); }
}

try {
    $cfg = deploy_load_config();
    if (!isset($cfg['host'])) { throw new RuntimeException('config FTP absente (install/_DEPLOY/config.json)'); }
    if ($cmd === 'list') { exit(ci_cmd_list($cfg)); }
    if ($cmd === 'import') {
        $who = array_shift($args);
        if ($who === null || $who === '') { throw new RuntimeException('Usage : import <id|nom>'); }
        exit(ci_cmd_import($cfg, $who, $opts));
    }
    fwrite(STDERR, "Usage :\n  php install/_DEPLOY/compte_import.php list\n  php install/_DEPLOY/compte_import.php import <id|nom> [--as <nom>] [--sans-medias] [--sans-site]\n");
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERREUR : ' . $e->getMessage() . "\n");
    exit(1);
}
