<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/models/ProductModel.php';
require_once __DIR__ . '/includes/admin_auth.php';

set_exception_handler(static function (Throwable $e): void {
    http_response_code(500);
    $message = $e->getMessage();
    $isDbError = str_contains($message, 'Conexiunea la bază de date a eșuat');
    ?>
    <!doctype html>
    <html lang="ro">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <link rel="icon" type="image/png" href="https://alinabradupozestorage.blob.core.windows.net/poze/favicon.png">
      <title>Eroare de server</title>
      <script src="https://cdn.tailwindcss.com"></script>
    </head>
    <body class="bg-zinc-50 text-zinc-800">
      <main class="max-w-3xl mx-auto p-6 md:p-10">
        <div class="bg-white border border-zinc-200 rounded-lg p-6">
          <h1 class="text-2xl font-semibold mb-3">Eroare de configurare</h1>
          <?php if ($isDbError): ?>
            <p class="mb-3">Aplicația nu se poate conecta la baza de date.</p>
            <p class="text-sm text-zinc-600">Setează în hosting credențialele corecte: <code>DB_HOST</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code>.</p>
          <?php else: ?>
            <p class="text-sm text-zinc-600">A apărut o eroare internă. Verifică jurnalele serverului.</p>
          <?php endif; ?>
        </div>
      </main>
    </body>
    </html>
    <?php
});

$path = routePath();
$routeParams = [];

if ($path === 'admin' || $path === 'admin/') {
    require __DIR__ . '/pages/admin/index.php';
    exit;
}
if ($path === 'admin/logout') {
    require __DIR__ . '/pages/admin/logout.php';
    exit;
}
if ($path === 'admin/produse') {
    adminRequireLogin();
    require __DIR__ . '/pages/admin/products.php';
    exit;
}
if ($path === 'admin/produse/nou') {
    adminRequireLogin();
    $routeParams['id'] = null;
    require __DIR__ . '/pages/admin/product_form.php';
    exit;
}
if ($path === 'admin/despre') {
    adminRequireLogin();
    require __DIR__ . '/pages/admin/about_gallery.php';
    exit;
}
if ($path === 'admin/contacte-chat') {
    adminRequireLogin();
    require __DIR__ . '/pages/admin/chat_contacts.php';
    exit;
}
if (preg_match('#^admin/produse/(\d+)$#', $path, $adm)) {
    adminRequireLogin();
    $routeParams['id'] = (int) $adm[1];
    require __DIR__ . '/pages/admin/product_form.php';
    exit;
}

if ($path === 'mail-diagnose') {
    adminRequireLogin();
    require __DIR__ . '/pages/mail-diagnose.php';
    exit;
}

if ($path === 'sitemap.xml') {
    header('Content-Type: application/xml; charset=utf-8');
    header('X-Robots-Tag: noindex');
    $sitemapUrls = [
        ['/', 'daily', '1.0', null],
        ['/magazin', 'daily', '0.9', null],
        ['/despre-noi', 'monthly', '0.6', null],
        ['/contact', 'monthly', '0.7', null],
        ['/politica-confidentialitate', 'yearly', '0.2', null],
        ['/politica-cookies', 'yearly', '0.2', null],
    ];
    try {
        foreach (array_keys(categorySeoConfig()) as $categorySlug) {
            if (ProductModel::byCategorySlug($categorySlug) !== []) {
                $sitemapUrls[] = [categoryPath($categorySlug), 'weekly', '0.8', null];
            }
        }
        foreach (ProductModel::filter() as $product) {
            $lastmod = !empty($product['created_at']) ? date('Y-m-d', (int) strtotime((string) $product['created_at'])) : null;
            $sitemapUrls[] = ['/produs/' . $product['slug'], 'weekly', '0.8', $lastmod];
        }
    } catch (Throwable $e) {
        // Fără bază de date, sitemap-ul conține măcar paginile statice.
    }
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($sitemapUrls as [$sitemapPath, $changefreq, $priority, $lastmod]) {
        echo '  <url><loc>' . e(absoluteUrl($sitemapPath)) . '</loc>'
            . ($lastmod ? '<lastmod>' . e($lastmod) . '</lastmod>' : '')
            . '<changefreq>' . $changefreq . '</changefreq><priority>' . $priority . '</priority></url>' . "\n";
    }
    echo '</urlset>';
    exit;
}

$routes = [
    '' => __DIR__ . '/pages/home.php',
    'magazin' => __DIR__ . '/pages/shop.php',
    'despre-noi' => __DIR__ . '/pages/about.php',
    'contact' => __DIR__ . '/pages/contact.php',
    'cos' => __DIR__ . '/pages/cart.php',
    'checkout' => __DIR__ . '/pages/checkout.php',
    'viber-comanda' => __DIR__ . '/pages/viber_order.php',
    'politica-confidentialitate' => __DIR__ . '/pages/privacy.php',
    'politica-cookies' => __DIR__ . '/pages/cookies.php',
    'cerere-date-personale' => __DIR__ . '/pages/data_subject_request.php',
    'api/chat-contact' => __DIR__ . '/pages/api/chat_contact.php',
];

if (isset($routes[$path])) {
    require $routes[$path];
    exit;
}

if (preg_match('#^produs/([a-z0-9-]+)$#', $path, $matches)) {
    $routeParams['slug'] = $matches[1];
    require __DIR__ . '/pages/product.php';
    exit;
}

if (preg_match('#^([a-z0-9-]+)/([a-z0-9-]+)$#', $path, $matches)) {
    $routeParams['category'] = $matches[1];
    foreach (categorySeoConfig() as $categorySlug => $categoryConfig) {
        if ($matches[1] === $categoryConfig['path']) {
            $routeParams['category'] = $categorySlug;
        }
    }
    $routeParams['subcategory'] = $matches[2];
    require __DIR__ . '/pages/categories.php';
    exit;
}

if (preg_match('#^([a-z0-9-]+)$#', $path, $matches)) {
    // Categorii: calea curată (ex. /imbracaminte-barbati) sau slug-ul din baza de date.
    foreach (categorySeoConfig() as $categorySlug => $categoryConfig) {
        if ($matches[1] === $categoryConfig['path']) {
            $routeParams['category'] = $categorySlug;
            require __DIR__ . '/pages/categories.php';
            exit;
        }
        if ($matches[1] === $categorySlug) {
            // Slug vechi, fără diacritice (ex. /mbrcminte-brbai) → redirect permanent la calea curată.
            header('Location: ' . url(categoryPath($categorySlug)), true, 301);
            exit;
        }
    }
}

http_response_code(404);
require __DIR__ . '/pages/404.php';
