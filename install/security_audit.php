<?php // /install/security_audit.php
// Audit de sécurité AUTONOME (V0.9.963) — lancé hors navigateur, ex. tâche planifiée Windows ou cron Linux :
//   php install/security_audit.php                         → audit du site local (http://localhost/ITINARY-R)
//   php install/security_audit.php --base=https://domaine/ITINARY-R
//   php install/security_audit.php --quiet                 → n'affiche que le résumé (code de sortie 2 si critique/élevé)
// Même moteur que l'onglet admin « Sécurité » (includes/security_audit.php) ; le rapport est enregistré dans
// storage/security/ et apparaît dans l'historique du panel. 100 % local, lecture seule.
//
// Exemples de planification (1 fois par jour) :
//   Windows : schtasks /Create /SC DAILY /ST 03:00 /TN "ITINARY-R audit" /TR "C:\xampp\php\php.exe C:\xampp\htdocs\ITINARY-R\install\security_audit.php --quiet"
//   Linux   : 0 3 * * * php /chemin/ITINARY-R/install/security_audit.php --quiet --base=https://domaine/ITINARY-R

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$opts  = getopt('', ['base::', 'quiet']);
$base  = rtrim((string) ($opts['base'] ?? 'http://localhost/ITINARY-R'), '/');
$quiet = array_key_exists('quiet', $opts);
$u = parse_url($base);
$_SERVER['HTTP_HOST']   = ($u['host'] ?? 'localhost') . (isset($u['port']) ? ':' . $u['port'] : '');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTPS']       = (($u['scheme'] ?? 'http') === 'https') ? 'on' : '';

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../db/init_db.php';
require __DIR__ . '/../includes/security_audit.php';

$r = secAuditRun(getDB(), $config, $base);
$r['source'] = 'cli';
secAuditSave($r);

echo 'Audit ITINARY-R ' . $r['date'] . ' — ' . $base . "\n";
if (!in_array(strtolower((string) ($u['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true)) {
    echo "NB : adresse distante — seuls les tests HTTP visent ce serveur ; code, configuration PHP (versions, display_errors)\n"
       . "     et fichiers (ex. install/_DEPLOY/config.json) sont ceux de CETTE machine. Pour le serveur : onglet Sécurité en ligne.\n";
}
echo 'Score ' . $r['score'] . '/100 — ' . implode(' · ', array_map(static fn($k, $v) => $k . ' ' . $v, array_keys($r['counts']), $r['counts'])) . "\n";
if (!$quiet) {
    foreach ($r['findings'] as $x) {
        echo str_pad(strtoupper($x['sev']), 9) . $x['title'] . (!empty($x['file']) ? '  [' . $x['file'] . (!empty($x['line']) ? ':' . $x['line'] : '') . ']' : '') . "\n";
    }
}
exit(($r['counts']['critical'] + $r['counts']['high']) > 0 ? 2 : 0);
