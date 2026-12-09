<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/storage_manager_auth.php';

if (isset($_GET['logout'])) {
    storageManagerLogout();
    redirectTo('/produs.php');
}

$loginError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['storage_login'])) {
    $pass = (string) ($_POST['password'] ?? '');
    if ($pass !== '' && storageManagerTryLogin($pass)) {
        $_SESSION['storage_manager_logged'] = true;
        redirectTo('/produs.php');
    }
    $loginError = 'Parolă incorectă.';
}

if (!storageManagerIsLoggedIn()) {
    require __DIR__ . '/pages/storage-manager-login.php';
    exit;
}

require_once __DIR__ . '/config/azure_storage.php';
$sasUrl = AZURE_STORAGE_SAS_URL;
if ($sasUrl === '' || !str_contains($sasUrl, '?')) {
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="ro"><meta charset="UTF-8"><meta name="robots" content="noindex">'
        . '<title>Manager poze — configurare</title><body style="font-family:system-ui;max-width:40rem;margin:3rem auto;padding:0 1rem">'
        . '<h1>Lipsește token-ul SAS Azure</h1><p>Setează <code>AZURE_STORAGE_SAS_URL</code> ca variabilă de mediu în Plesk '
        . 'sau creează <code>config/azure_storage.local.php</code> (vezi <code>config/azure_storage.local.php.example</code>).</p></body></html>';
    exit;
}
require __DIR__ . '/pages/storage-manager.php';
