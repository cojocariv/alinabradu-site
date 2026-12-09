<?php
declare(strict_types=1);

/**
 * SAS container „poze” — folosit DOAR de managerul de poze (/produs.php), după autentificare.
 *
 * Token-ul NU se mai ține în repository (repo-ul e public). Setează-l pe server într-unul din moduri:
 *   1. variabila de mediu AZURE_STORAGE_SAS_URL (Plesk → PHP Settings / Apache env), sau
 *   2. fișierul config/azure_storage.local.php (ignorat de git), vezi azure_storage.local.php.example.
 */
if (!defined('AZURE_STORAGE_SAS_URL')) {
    $localFile = __DIR__ . '/azure_storage.local.php';
    if (is_readable($localFile)) {
        require $localFile;
    }
}
if (!defined('AZURE_STORAGE_SAS_URL')) {
    $env = getenv('AZURE_STORAGE_SAS_URL');
    define('AZURE_STORAGE_SAS_URL', is_string($env) ? $env : '');
}
