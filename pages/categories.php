<?php
declare(strict_types=1);
require_once __DIR__ . '/../models/ProductModel.php';
require_once __DIR__ . '/../includes/shop_product_card.php';
if (!defined('SITE_PHONE_TEL')) {
    require_once __DIR__ . '/../config/contact.php';
}

$category = (string) ($routeParams['category'] ?? '');
$subcategory = $routeParams['subcategory'] ?? null;
$products = ProductModel::byCategorySlug($category, $subcategory);

// Categorie/subcategorie inexistentă sau goală → 404 real (nu o pagină goală cu 200, pe care Google o vede ca „soft 404”).
if ($products === []) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    return;
}

$categoryConfig = categorySeoConfig()[$category] ?? null;
$categoryName = $categoryConfig['name'] ?? (string) ($products[0]['category'] ?? 'Categorie');
$categoryPathValue = categoryPath($category);
$subcategoryName = null;
if ($subcategory) {
    $subcategoryName = (string) ($products[0]['subcategory'] ?? '');
    if ($subcategoryName === '') {
        $subcategoryName = ucwords(str_replace('-', ' ', (string) $subcategory));
    }
}

if ($subcategoryName !== null) {
    $categoryH1 = $categoryName . ' — ' . $subcategoryName;
    $seo = [
        'title' => $subcategoryName . ' — ' . $categoryName . ' | Alina Bradu',
        'description' => metaDescription($subcategoryName . ': ' . $categoryName . ' cu broderie tradițională moldovenească de la Alina Bradu. Comandă online sau în magazinele din Chișinău.'),
        'canonical' => absoluteUrl($categoryPathValue . '/' . $subcategory),
    ];
    $categoryIntro = $categoryConfig['intro'] ?? '';
} else {
    $categoryH1 = $categoryConfig['h1'] ?? $categoryName;
    $seo = [
        'title' => $categoryConfig['title'] ?? ($categoryName . ' | Alina Bradu'),
        'description' => $categoryConfig['description'] ?? metaDescription($categoryName . ' cu broderie tradițională moldovenească de la Alina Bradu, Chișinău.'),
        'canonical' => absoluteUrl($categoryPathValue),
    ];
    $categoryIntro = $categoryConfig['intro'] ?? '';
}
$seo['image'] = ProductModel::getPrimaryImageUrl($products[0]);

$categoryBreadcrumb = [['Acasă', '/'], ['Magazin', '/magazin'], [$categoryName, $categoryPathValue]];
if ($subcategoryName !== null) {
    $categoryBreadcrumb[] = [$subcategoryName, $categoryPathValue . '/' . $subcategory];
}

$itemList = [];
foreach (array_slice($products, 0, 30) as $i => $product) {
    $itemList[] = [
        '@type' => 'ListItem',
        'position' => $i + 1,
        'url' => absoluteUrl('/produs/' . $product['slug']),
        'name' => (string) $product['name'],
    ];
}

require __DIR__ . '/../includes/header.php';
?>
<?= jsonLdScript(breadcrumbSchema($categoryBreadcrumb)) ?>
<?= jsonLdScript([
    '@context' => 'https://schema.org',
    '@type' => 'CollectionPage',
    'name' => $categoryH1,
    'url' => $seo['canonical'],
    'description' => $seo['description'],
    'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($products), 'itemListElement' => $itemList],
]) ?>
<section class="max-w-7xl mx-auto px-4 md:px-6 py-10 md:py-12">
  <nav class="text-sm text-ink-muted mb-4" aria-label="Breadcrumb">
    <?php foreach ($categoryBreadcrumb as $i => [$crumbName, $crumbPath]): ?>
      <?php if ($i > 0): ?><span aria-hidden="true"> / </span><?php endif; ?>
      <?php if ($i < count($categoryBreadcrumb) - 1): ?>
        <a href="<?= e(url($crumbPath)) ?>" class="hover:text-gold"><?= e($crumbName) ?></a>
      <?php else: ?>
        <span aria-current="page"><?= e($crumbName) ?></span>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>
  <h1 class="font-serif text-4xl md:text-5xl text-ink mb-3 font-medium tracking-tight"><?= e($categoryH1) ?></h1>
  <?php if ($categoryIntro !== ''): ?>
    <p class="text-ink-soft max-w-2xl mb-8"><?= e($categoryIntro) ?></p>
  <?php endif; ?>
  <p class="text-sm text-ink-muted mb-6"><?= count($products) ?> produse</p>
  <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php foreach ($products as $product): ?>
      <?php renderShopProductCard($product); ?>
    <?php endforeach; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
