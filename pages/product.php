<?php
declare(strict_types=1);
require_once __DIR__ . '/../models/ProductModel.php';
if (!defined('SITE_PHONE_TEL')) {
    require_once __DIR__ . '/../config/contact.php';
}
$slug = $routeParams['slug'] ?? '';
$product = ProductModel::bySlug($slug);
$productImages = [];
if ($product) {
    $productImages = ProductModel::getImageUrls((int) $product['id']);
    if (empty($productImages)) {
        $productImages = [cleanImageUrl((string) $product['image'])];
    }
}
if (!$product) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ((int) ($product['in_stock'] ?? 1) !== 1) {
        redirectTo('/contact?' . http_build_query([
            'produs' => $product['slug'],
            'marime' => trim((string) ($_POST['marime'] ?? $_POST['size'] ?? '')),
            'cantitate' => max(1, min(99, (int) ($_POST['cantitate'] ?? $_POST['quantity'] ?? 1))),
        ]));
    }
    $size = $_POST['size'] ?? '';
    $qtyAdd = max(1, min(99, (int) ($_POST['quantity'] ?? 1)));
    $validSizes = array_map('trim', explode(',', (string) $product['size']));
    if (in_array($size, $validSizes, true)) {
        $key = $product['id'] . ':' . $size;
        $prev = (int) ($_SESSION['cart'][$key]['qty'] ?? 0);
        $_SESSION['cart'][$key] = [
            'id' => (int) $product['id'],
            'name' => $product['name'],
            'slug' => $product['slug'],
            'price' => (float) $product['price'],
            'image' => ProductModel::getPrimaryImageUrl($product),
            'selected_size' => $size,
            'qty' => $prev + $qtyAdd,
        ];
        redirectTo('/cos');
    }
}

$similar = ProductModel::similar((int) $product['id'], $product['category']);
$productCategorySlug = (string) ($product['category_slug'] ?? '');
$productCategoryConfig = categorySeoConfig()[$productCategorySlug] ?? null;
$productCategoryName = $productCategoryConfig['name'] ?? (string) $product['category'];
$productPrice = (float) $product['price'];
$seoDescriptionSuffix = 'Comandă online sau în magazinele din Chișinău.';
$seoDescriptionText = metaDescription((string) $product['description'], 155 - mb_strlen($seoDescriptionSuffix) - 1);
$seo = [
    'title' => $product['name'] . ($productPrice > 0 ? ' — ' . formatPrice($productPrice) : '') . ' | Alina Bradu',
    'description' => trim($seoDescriptionText . ' ' . $seoDescriptionSuffix),
    'type' => 'product',
    'image' => $productImages[0] ?? cleanImageUrl((string) $product['image']),
    'canonical' => absoluteUrl('/produs/' . $product['slug']),
    'price' => $productPrice > 0 ? $productPrice : null,
];
$productMainImage = (string) ($productImages[0] ?? '');
$headPreloadImage = $productMainImage !== '' ? imageUrl($productMainImage, 960) : '';
require __DIR__ . '/../includes/header.php';
$inStockProduct = (int) ($product['in_stock'] ?? 1) === 1;
$orderMessage = productOrderMessage(
    (string) $product['name'],
    (string) $product['slug'],
    (string) ($productImages[0] ?? $product['image'])
);
$whatsAppUrl = productWhatsAppOrderUrl($orderMessage);
$viberUrl = productViberOrderUrl($orderMessage);
$chatSource = 'product';
$chatProductId = (int) $product['id'];
$chatProductSlug = (string) $product['slug'];
$chatProductName = (string) $product['name'];
$offerAvailability = $inStockProduct ? 'https://schema.org/InStock' : 'https://schema.org/PreOrder';
$productUrl = absoluteUrl('/produs/' . $product['slug']);
$productSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'Product',
    '@id' => $productUrl . '#product',
    'name' => $product['name'],
    'description' => trim(strip_tags((string) $product['description'])),
    'image' => $productImages,
    'sku' => 'AB-' . (int) $product['id'],
    'url' => $productUrl,
    'category' => $productCategoryName,
    'brand' => ['@type' => 'Brand', 'name' => 'Alina Bradu'],
    'manufacturer' => ['@id' => siteUrl() . '/#organization'],
];
if ($productPrice > 0) {
    $productSchema['offers'] = [
        '@type' => 'Offer',
        'url' => $productUrl,
        'priceCurrency' => 'MDL',
        'price' => number_format($productPrice, 2, '.', ''),
        'priceValidUntil' => date('Y-12-31'),
        'availability' => $offerAvailability,
        'itemCondition' => 'https://schema.org/NewCondition',
        'seller' => ['@id' => siteUrl() . '/#organization'],
    ];
}
$productSizes = array_values(array_filter(array_map('trim', explode(',', (string) $product['size']))));
if ($productSizes !== []) {
    $productSchema['size'] = $productSizes;
}
$productBreadcrumb = [['Acasă', '/'], ['Magazin', '/magazin']];
if ($productCategoryConfig !== null) {
    $productBreadcrumb[] = [$productCategoryName, categoryPath($productCategorySlug)];
}
$productBreadcrumb[] = [(string) $product['name'], '/produs/' . $product['slug']];
?>
<?= jsonLdScript($productSchema) ?>
<?= jsonLdScript(breadcrumbSchema($productBreadcrumb)) ?>
<nav class="max-w-7xl mx-auto px-4 pt-6 text-sm text-ink-muted" aria-label="Breadcrumb">
  <?php foreach ($productBreadcrumb as $i => [$crumbName, $crumbPath]): ?>
    <?php if ($i > 0): ?><span aria-hidden="true"> / </span><?php endif; ?>
    <?php if ($i < count($productBreadcrumb) - 1): ?>
      <a href="<?= e(url($crumbPath)) ?>" class="hover:text-gold"><?= e($crumbName) ?></a>
    <?php else: ?>
      <span aria-current="page"><?= e($crumbName) ?></span>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
<section class="max-w-7xl mx-auto px-4 py-10 grid md:grid-cols-2 gap-10">
  <div>
    <div class="space-y-3">
      <div class="rounded-lg bg-[#fffaf2] border border-[#eadfc9] p-3">
        <img id="product-main-img" src="<?= e(imageUrl($productMainImage, 960)) ?>" srcset="<?= e(imageSrcset($productMainImage, [480, 720, 960, 1280])) ?>" sizes="(min-width: 768px) 600px, 100vw" alt="<?= e($product['name']) ?>" class="w-full rounded-lg object-contain max-h-[min(80vh,680px)]" fetchpriority="high">
      </div>
      <?php if (count($productImages) > 1): ?>
        <div class="flex flex-wrap gap-2 justify-center">
          <?php foreach ($productImages as $i => $imgUrl): ?>
            <button type="button" class="product-thumb border-2 rounded overflow-hidden w-20 h-20 bg-[#fff6ea] shrink-0 <?= $i === 0 ? 'border-gold' : 'border-transparent opacity-80 hover:opacity-100' ?>" data-src="<?= e(imageUrl($imgUrl, 960)) ?>" data-srcset="<?= e(imageSrcset($imgUrl, [480, 720, 960, 1280])) ?>" aria-label="Imagine <?= $i + 1 ?>: <?= e($product['name']) ?>">
              <img src="<?= e(imageUrl($imgUrl, 240)) ?>" alt="" class="w-full h-full object-contain p-1 bg-[#fff6ea]" width="80" height="80" loading="lazy" decoding="async">
            </button>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <div>
    <h1 class="product-title product-title--page"><?= e($product['name']) ?></h1>
    <p class="text-gold text-2xl font-semibold"><?= e(formatPrice((float) $product['price'])) ?></p>
    <?php if ($inStockProduct): ?>
      <p class="mt-1 mb-4 text-sm font-medium text-gold">În stoc</p>
    <?php else: ?>
      <p class="mt-1 mb-4 text-sm font-medium text-zinc-500">La comanda</p>
    <?php endif; ?>
    <p class="text-zinc-600 mb-6"><?= nl2br(e($product['description'])) ?></p>
    <?php if ($inStockProduct): ?>
    <form method="post" class="space-y-4">
      <label class="block font-medium">Mărime</label>
      <select name="size" required class="w-full border p-2 rounded">
        <option value="">Selectează mărimea</option>
        <?php foreach (explode(',', (string) $product['size']) as $size): ?>
          <option value="<?= e(trim($size)) ?>"><?= e(trim($size)) ?></option>
        <?php endforeach; ?>
      </select>
      <div>
        <label class="block font-medium mb-1" for="product-qty">Cantitate</label>
        <input
          id="product-qty"
          type="number"
          name="quantity"
          min="1"
          max="99"
          value="1"
          required
          class="w-full max-w-[8rem] border p-2 rounded"
        >
      </div>
      <div class="product-page-actions">
        <button type="submit" class="bg-zinc-900 text-white px-6 py-3 rounded hover:bg-zinc-700">Adaugă în coș</button>
        <?php require __DIR__ . '/../includes/product_order_chat_buttons.php'; ?>
      </div>
    </form>
    <?php else: ?>
    <form action="<?= e(url('/contact')) ?>" method="get" class="space-y-4">
      <input type="hidden" name="produs" value="<?= e($product['slug']) ?>">
      <label class="block font-medium" for="com-marime">Mărime dorită</label>
      <select id="com-marime" name="marime" required class="w-full border p-2 rounded">
        <option value="">Selectează mărimea</option>
        <?php foreach (explode(',', (string) $product['size']) as $size): ?>
          <?php $sz = trim($size); ?>
          <option value="<?= e($sz) ?>"><?= e($sz) ?></option>
        <?php endforeach; ?>
      </select>
      <div>
        <label class="block font-medium mb-1" for="com-qty">Cantitate</label>
        <input id="com-qty" type="number" name="cantitate" min="1" max="99" value="1" required class="w-full max-w-[8rem] border p-2 rounded">
      </div>
      <p class="text-sm text-zinc-500">Produs la comandă — vei fi redirecționat către formularul de contact pentru a finaliza cererea.</p>
      <div class="product-page-actions">
        <button type="submit" class="bg-zinc-900 text-white px-6 py-3 rounded hover:bg-zinc-700">Adaugă în coș</button>
        <?php
        $whatsAppLabel = 'Solicitare la comandă';
        $viberLabel = 'Solicitare pe Viber';
        require __DIR__ . '/../includes/product_order_chat_buttons.php';
        ?>
      </div>
    </form>
    <?php endif; ?>
  </div>
</section>
<section class="max-w-7xl mx-auto px-4 pb-12">
  <h2 class="font-serif text-2xl mb-4">Produse similare</h2>
  <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
    <?php foreach ($similar as $item): ?>
      <a href="<?= e(url('/produs/' . $item['slug'])) ?>" class="bg-white rounded shadow-sm overflow-hidden card-hover">
        <?php $similarImg = ProductModel::getPrimaryImageUrl($item); ?>
        <img src="<?= e(imageUrl($similarImg, 480)) ?>" srcset="<?= e(imageSrcset($similarImg, [360, 480, 720])) ?>" sizes="(min-width: 1024px) 300px, (min-width: 640px) 50vw, 100vw" alt="<?= e($item['name']) ?>" class="h-56 w-full object-cover" loading="lazy" decoding="async">
        <div class="p-3">
          <p class="product-name"><?= e($item['name']) ?></p>
          <p class="text-gold font-semibold"><?= e(formatPrice((float) $item['price'])) ?></p>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php if (count($productImages) > 1): ?>
<script>
(function () {
  var main = document.getElementById('product-main-img');
  if (!main) return;
  document.querySelectorAll('.product-thumb').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var src = btn.getAttribute('data-src');
      if (src) {
        main.srcset = btn.getAttribute('data-srcset') || '';
        main.src = src;
      }
      document.querySelectorAll('.product-thumb').forEach(function (b) {
        var active = b === btn;
        b.classList.toggle('border-gold', active);
        b.classList.toggle('border-transparent', !active);
        b.classList.toggle('opacity-80', !active);
      });
    });
  });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
