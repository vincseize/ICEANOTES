<?php // /manifest.php
// Manifeste PWA généré depuis config/app.json — chemins calculés (aucun chemin en dur).
require_once __DIR__ . '/config/database.php';

$base = basePath(); // ex: /ICEANOTES (ou '' à la racine du serveur)
$app  = json_decode(file_get_contents(BASE_PATH . '/config/app.json'), true) ?: [];

header('Content-Type: application/manifest+json; charset=utf-8');

echo json_encode([
    'name'             => trim(($app['name'] ?? 'ICEANOTES') . ' ' . ($app['app_version'] ?? '')),
    'short_name'       => $app['name'] ?? 'ICEANOTES',
    'description'      => 'Application de notation - ICEA',
    'start_url'        => $base . '/pages/accueil.php',
    'scope'            => $base . '/',
    'display'          => 'standalone',
    'orientation'      => 'portrait-primary',
    'background_color' => '#f9fafb',
    'theme_color'      => '#2563eb',
    'lang'             => 'fr',
    'dir'              => 'ltr',
    'categories'       => ['education', 'productivity'],
    'icons'            => [
        ['src' => "$base/assets/icons/icon-192.png",          'sizes' => '192x192', 'type' => 'image/png',      'purpose' => 'any'],
        ['src' => "$base/assets/icons/icon-512.png",          'sizes' => '512x512', 'type' => 'image/png',      'purpose' => 'any'],
        ['src' => "$base/assets/icons/icon-maskable-192.png", 'sizes' => '192x192', 'type' => 'image/png',      'purpose' => 'maskable'],
        ['src' => "$base/assets/icons/icon-maskable-512.png", 'sizes' => '512x512', 'type' => 'image/png',      'purpose' => 'maskable'],
        ['src' => "$base/assets/icons/icon-192.svg",          'sizes' => '192x192', 'type' => 'image/svg+xml',  'purpose' => 'any'],
        ['src' => "$base/assets/icons/icon-512.svg",          'sizes' => '512x512', 'type' => 'image/svg+xml',  'purpose' => 'any'],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
