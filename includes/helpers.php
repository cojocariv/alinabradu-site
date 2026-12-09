<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    // Transliterare diacritice (ă→a, ș→s etc.), ca slug-urile să fie lizibile: „bluza-…”, nu „bluz-…”.
    $text = strtr($text, [
        'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
        'é' => 'e', 'è' => 'e', 'ö' => 'o', 'ü' => 'u', 'ç' => 'c',
    ]);
    $text = preg_replace('/[^a-z0-9\s-]/u', '', $text) ?? '';
    $text = preg_replace('/[\s-]+/', '-', $text) ?? '';
    return trim($text, '-');
}

function formatPrice(float $price): string
{
    if ($price <= 0) {
        return 'Preț la cerere';
    }
    return number_format($price, 2, ',', '.') . ' MDL';
}

function cartItemsCount(): int
{
    return array_sum(array_map(static fn(array $item): int => (int) $item['qty'], $_SESSION['cart'] ?? []));
}

function currentUrlPath(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    return $path ?: '/';
}

function appBasePath(): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $baseDir = rtrim(str_replace('/index.php', '', $scriptName), '/');
    return $baseDir === '' ? '' : $baseDir;
}

function routePath(): string
{
    $path = currentUrlPath();
    $base = appBasePath();
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    return trim($path, '/');
}

function url(string $path = '/'): string
{
    $base = appBasePath();
    $path = '/' . ltrim($path, '/');
    if ($path === '//') {
        $path = '/';
    }
    return ($base === '' ? '' : $base) . $path;
}

function redirectTo(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function seoDefaults(): array
{
    return [
        'title' => 'Alina Bradu - Magazin rochii tradiționale',
        'description' => 'Boutique premium cu rochii, bluze și fuste tradiționale moldovenești, lucrate cu atenție la detalii.',
        'keywords' => 'rochii populare moldovenești, rochie tradițională, bluză tradițională, fustă populară, costum popular, rochie mireasă tradițională',
        'image' => 'https://alinabradupozestorage.blob.core.windows.net/poze/Rectangle-1-5.png',
        'type' => 'website',
    ];
}

function mergeSeo(array $seo): array
{
    return array_merge(seoDefaults(), $seo);
}

/**
 * Adresa publică a site-ului (fără „/” la final), folosită pentru canonical, sitemap, Open Graph și schema.org.
 * Pe hosting se poate suprascrie cu variabila de mediu SITE_URL (ex. pe un subdomeniu de test).
 */
function siteUrl(): string
{
    static $cached = null;
    if ($cached === null) {
        $env = getenv('SITE_URL');
        $cached = rtrim(is_string($env) && $env !== '' ? $env : 'https://alinabradu.com', '/');
    }
    return $cached;
}

/** URL absolut pentru o cale internă, ex. absoluteUrl('/magazin') → https://alinabradu.com/magazin */
function absoluteUrl(string $path = '/'): string
{
    return siteUrl() . url($path);
}

/** Descriere scurtă pentru meta description: fără HTML, spații normalizate, tăiată la cuvânt întreg. */
function metaDescription(string $text, int $max = 155): string
{
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8')) ?? '');
    if (mb_strlen($text) <= $max) {
        return $text;
    }
    $cut = mb_substr($text, 0, $max - 1);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > $max * 0.6) {
        $cut = mb_substr($cut, 0, $space);
    }
    return rtrim($cut, " ,.;:-–") . '…';
}

/** Containerul Azure cu poze (citire publică). */
const AZURE_PUBLIC_CONTAINER_URL = 'https://alinabradupozestorage.blob.core.windows.net/poze/';

/**
 * Curăță un URL de imagine: elimină token-ul SAS (?sp=…&sig=…) din linkurile către containerul Azure.
 * Containerul permite citire publică, deci token-ul nu e necesar — și nu trebuie expus în pagini.
 */
function cleanImageUrl(string $imageUrl): string
{
    $imageUrl = trim($imageUrl);
    if (str_contains($imageUrl, '.blob.core.windows.net/') && str_contains($imageUrl, '?')) {
        $imageUrl = explode('?', $imageUrl, 2)[0];
    }
    return $imageUrl;
}

/**
 * URL de imagine redimensionată (WebP, cache pe server) prin /img.php, pentru pozele din containerul Azure.
 * Pentru alte imagini returnează URL-ul curățat, neschimbat.
 */
function imageUrl(string $imageUrl, int $width): string
{
    $imageUrl = cleanImageUrl($imageUrl);
    if (!str_starts_with($imageUrl, AZURE_PUBLIC_CONTAINER_URL)) {
        return $imageUrl;
    }
    $blobPath = substr($imageUrl, strlen(AZURE_PUBLIC_CONTAINER_URL));
    if ($blobPath === '' || !preg_match('/\.(jpe?g|png|webp)$/i', $blobPath)) {
        return $imageUrl;
    }
    return url('/img.php') . '?w=' . $width . '&src=' . rawurlencode($blobPath);
}

/** Atribut srcset pentru imageUrl() la mai multe lățimi. */
function imageSrcset(string $imageUrl, array $widths): string
{
    $parts = [];
    foreach ($widths as $w) {
        $parts[] = imageUrl($imageUrl, (int) $w) . ' ' . (int) $w . 'w';
    }
    return implode(', ', $parts);
}

/**
 * Categorii publice: slug din baza de date → date SEO și calea curată din URL.
 * „path” diferă de slug doar unde slug-ul vechi a pierdut diacriticele (ex. mbrcminte-brbai).
 *
 * @return array<string, array{path:string,name:string,title:string,h1:string,description:string,intro:string}>
 */
function categorySeoConfig(): array
{
    return [
        'rochii' => [
            'path' => 'rochii',
            'name' => 'Rochii',
            'title' => 'Rochii tradiționale brodate în Chișinău | Alina Bradu',
            'h1' => 'Rochii tradiționale brodate',
            'description' => 'Rochii tradiționale moldovenești cu broderie artizanală: colecții de autor, rochii de mireasă și de ocazie. Comandă online sau vizitează magazinele din Chișinău.',
            'intro' => 'Rochii cu broderie inspirată din portul popular moldovenesc, croite pentru ocazii speciale și pentru purtare de zi cu zi.',
        ],
        'bluze' => [
            'path' => 'bluze',
            'name' => 'Bluze',
            'title' => 'Ii și bluze tradiționale brodate | Alina Bradu',
            'h1' => 'Ii și bluze tradiționale',
            'description' => 'Ii și bluze brodate cu motive populare moldovenești, din materiale naturale. Livrare în Moldova și magazine în Chișinău.',
            'intro' => 'Bluze și ii brodate, care îmbină motivele tradiționale cu croieli contemporane.',
        ],
        'fuste' => [
            'path' => 'fuste',
            'name' => 'Fuste',
            'title' => 'Fuste populare și tradiționale | Alina Bradu',
            'h1' => 'Fuste tradiționale',
            'description' => 'Fuste inspirate din portul popular, potrivite cu ii și bluze brodate. Descoperă colecția Alina Bradu online sau în magazinele din Chișinău.',
            'intro' => 'Fuste care completează perfect o ie sau o bluză brodată.',
        ],
        'mbrcminte-brbai' => [
            'path' => 'imbracaminte-barbati',
            'name' => 'Îmbrăcăminte bărbați',
            'title' => 'Cămăși brodate pentru bărbați | Alina Bradu',
            'h1' => 'Îmbrăcăminte tradițională pentru bărbați',
            'description' => 'Cămăși brodate și îmbrăcăminte tradițională pentru bărbați, cu motive moldovenești. Comandă online sau în magazinele din Chișinău.',
            'intro' => 'Cămăși bărbătești cu broderie tradițională, pentru nunți, sărbători și evenimente.',
        ],
        'copii' => [
            'path' => 'copii',
            'name' => 'Copii',
            'title' => 'Haine tradiționale pentru copii | Alina Bradu',
            'h1' => 'Haine tradiționale pentru copii',
            'description' => 'Haine brodate în stil tradițional pentru copii: ii, rochițe și cămăși pentru sărbători. Alina Bradu, Chișinău.',
            'intro' => 'Piese brodate pentru cei mici, pentru sărbători și evenimente în familie.',
        ],
        'home-decor' => [
            'path' => 'home-decor',
            'name' => 'Home decor',
            'title' => 'Decor tradițional pentru casă | Alina Bradu',
            'h1' => 'Home decor',
            'description' => 'Obiecte de decor cu broderie tradițională moldovenească pentru casă. Alina Bradu, Chișinău.',
            'intro' => 'Decor brodat care aduce tradiția în casa ta.',
        ],
    ];
}

/** Calea publică a unei categorii (ex. „/rochii”), după slug-ul din baza de date. */
function categoryPath(string $categorySlug): string
{
    $config = categorySeoConfig();
    return '/' . ($config[$categorySlug]['path'] ?? $categorySlug);
}

/** Schema JSON-LD ca tag <script>, sigur pentru HTML. */
function jsonLdScript(array $data): string
{
    return '<script type="application/ld+json">'
        . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)
        . '</script>';
}

/** BreadcrumbList schema.org din perechi [nume, cale]. */
function breadcrumbSchema(array $items): array
{
    $list = [];
    foreach (array_values($items) as $i => [$name, $path]) {
        $list[] = [
            '@type' => 'ListItem',
            'position' => $i + 1,
            'name' => $name,
            'item' => absoluteUrl($path),
        ];
    }
    return [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => $list,
    ];
}

/** Mesaj precompletat pentru comandă WhatsApp / Viber. */
function productOrderMessage(string $productName, string $productSlug, string $imageUrl): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $productPath = url('/produs/' . $productSlug);
    $productUrl = $host !== '' ? ($scheme . '://' . $host . $productPath) : $productPath;

    return "Bună! Doresc să comand produsul \"{$productName}\".\n"
        . "Link produs: {$productUrl}\n"
        . "Poză produs: {$imageUrl}";
}

function productWhatsAppOrderUrl(string $plainMessage): string
{
    if (!defined('SITE_PHONE_TEL')) {
        require_once __DIR__ . '/../config/contact.php';
    }
    $phone = preg_replace('/\D+/', '', (string) SITE_PHONE_TEL) ?? '';

    return 'https://wa.me/' . $phone . '?text=' . rawurlencode($plainMessage);
}

/** Link deep Viber (chat + mesaj draft) — folosit din pagina popup. */
function viberChatDeepLink(string $plainMessage): string
{
    if (!defined('SITE_PHONE_TEL')) {
        require_once __DIR__ . '/../config/contact.php';
    }
    $phone = ltrim(preg_replace('/\D+/', '', (string) SITE_PHONE_TEL) ?? '', '+');

    return 'viber://chat?number=%2B' . $phone . '&draft=' . rawurlencode($plainMessage);
}

/** URL pagină popup (mesaj vizibil pe desktop + deschidere Viber). */
function productViberOrderUrl(string $plainMessage): string
{
    return url('/viber-comanda?text=' . rawurlencode($plainMessage));
}

function clientIpAddress(): string
{
    $candidates = [
        (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''),
        (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
    ];

    foreach ($candidates as $raw) {
        if ($raw === '') {
            continue;
        }
        $first = trim(explode(',', $raw)[0]);
        if (filter_var($first, FILTER_VALIDATE_IP)) {
            return $first;
        }
    }

    return '';
}
