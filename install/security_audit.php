<?php // /install/security_audit.php
// Audit de sécurité ICEANOTES — point d'entrée CLI (lecture seule, aucun effet de bord).
//
//   php install/security_audit.php
//
// Deux niveaux d'audit :
//  1. Audit statique documenté : install/AUDIT_SECURITE.md (re-daté à chaque version, cycle cppDEP).
//  2. Audit statique AUTOMATISÉ : unitTests/tests/SecuriteTest.php, à lancer avec :
//       php unitTests/phpunit.phar -c unitTests/phpunit.xml --filter SecuriteTest
//     Il vérifie : aucune sortie brute de superglobale (XSS), aucun SQL dynamique hors _SANDBOX,
//     aucune fonction d'exécution de code, les .htaccess « deny all », le .gitignore.

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

echo "Audit securite ICEANOTES — " . date('Y-m-d H:i') . "\n\n";
echo "1) Audit documente (re-date a chaque version) : install/AUDIT_SECURITE.md\n";
echo "2) Audit automatise (SecuriteTest) :\n";
echo "     php unitTests/phpunit.phar -c unitTests/phpunit.xml --filter SecuriteTest\n";
exit(0);
