
<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$basePath = '';

$validImagePath = static function ($path): ?string {
    $path = trim((string)($path ?? ''));

    if (
        $path === '' ||
        str_contains($path, '..') ||
        str_contains($path, "\0") ||
        preg_match('~^(https?:)?//~i', $path)
    ) {
        return null;
    }

    $path = ltrim(str_replace('\\', '/', $path), '/');

    $absolutePath = __DIR__ . DIRECTORY_SEPARATOR .
        str_replace('/', DIRECTORY_SEPARATOR, $path);

    return is_file($absolutePath) ? $path : null;
};

$products = [];
$validProducts = [];
$fallbackImage = null;

$sql = "
    SELECT
        p.product_id,
        p.product_name,
        p.description,
        p.price,
        p.is_featured,
        p.category_id,
        c.category_name,
        (
            SELECT pi.image_url
            FROM productimages pi
            WHERE pi.product_id = p.product_id
            ORDER BY pi.image_id ASC
            LIMIT 1
        ) AS image_url
    FROM products p
    LEFT JOIN categories c
        ON c.category_id = p.category_id
    ORDER BY
        p.is_featured DESC,
        p.created_at DESC,
        p.product_id DESC
";

$result = $conn->query($sql);

if ($result) {
    $allProducts = $result->fetch_all(MYSQLI_ASSOC);

    foreach ($allProducts as $product) {
        $product['image_path'] = $validImagePath($product['image_url']);

        if ($product['image_path'] !== null) {
            $validProducts[] = $product;
        }
    }

    $fallbackImage = $validProducts[0]['image_path'] ?? null;

    $products = array_slice($allProducts, 0, 8);

    foreach ($products as &$product) {
        $product['image_path'] = $validImagePath($product['image_url'])
            ?? $fallbackImage;
    }

    unset($product);
} else {
    error_log('STYLEMATE Home products error: ' . $conn->error);
}

$heroSlides = [];
$usedHeroCategories = [];
$usedHeroProducts = [];

foreach ($validProducts as $product) {
    $categoryId = (int)($product['category_id'] ?? 0);

    if (
        $categoryId > 0 &&
        !isset($usedHeroCategories[$categoryId])
    ) {
        $heroSlides[] = $product;
        $usedHeroCategories[$categoryId] = true;
        $usedHeroProducts[(int)$product['product_id']] = true;
    }

    if (count($heroSlides) >= 6) {
        break;
    }
}

if (count($heroSlides) < 6) {
    foreach ($validProducts as $product) {
        $productId = (int)$product['product_id'];

        if (!isset($usedHeroProducts[$productId])) {
            $heroSlides[] = $product;
            $usedHeroProducts[$productId] = true;
        }

        if (count($heroSlides) >= 6) {
            break;
        }
    }
}

$categoryTiles = [];

$categoryResult = $conn->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name ASC
");

if ($categoryResult) {
    $categories = $categoryResult->fetch_all(MYSQLI_ASSOC);

    foreach ($categories as $category) {
        $categoryId = (int)$category['category_id'];

        foreach ($validProducts as $product) {
            if ((int)$product['category_id'] === $categoryId) {
                $categoryTiles[] = [
                    'category_id' => $categoryId,
                    'category_name' => $category['category_name'],
                    'image_path' => $product['image_path']
                ];

                break;
            }
        }

        if (count($categoryTiles) >= 4) {
            break;
        }
    }
}

page_header('Discover Your Style', '', 'home-page');
?>

<section class="home-hero">
    <div class="hero-copy">
        <span class="eyebrow reveal">THE STYLEMATE EDIT · NEW SEASON</span>
        <h1 class="reveal">Wear what<br>moves you.</h1>
        <p class="reveal">A thoughtful collection of everyday pieces, made to mix, match and make your own. Find your next favourite look.</p>

        <div class="reveal">
            <a class="btn" href="pages/shop.php">Explore the collection <span>↗</span></a>
        </div>

        <?php if (count($heroSlides) > 1): ?>
            <div class="hero-dots" data-hero-dots>
                <?php foreach ($heroSlides as $index => $slide): ?>
                    <button
                        class="<?= $index === 0 ? 'active' : '' ?>"
                        aria-label="Slide <?= $index + 1 ?>"
                        type="button"
                    ></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="hero-visual" data-hero-slider>
        <?php foreach ($heroSlides as $index => $slide): ?>
            <img
                class="<?= $index === 0 ? 'active' : '' ?>"
                src="<?= e($slide['image_path']) ?>"
                alt="<?= e($slide['product_name']) ?>"
                <?= $index === 0 ? '' : 'loading="lazy"' ?>
            >
        <?php endforeach; ?>

        <?php if (!empty($heroSlides)): ?>
            <span class="hero-index">
                01 / <?= str_pad((string)count($heroSlides), 2, '0', STR_PAD_LEFT) ?>
            </span>
        <?php endif; ?>
    </div>
</section>

<section class="home-intro container reveal">
    <span class="eyebrow">A LITTLE MORE YOU</span>
    <h2>Good style is not about having more. It is about choosing well.</h2>
    <p>Explore versatile pieces and discover simple combinations that feel naturally yours.</p>
</section>

<section class="container reveal">
    <div class="section-heading">
        <div>
            <span class="eyebrow">SHOP BY CATEGORY</span>
            <h2>Find your kind of style</h2>
        </div>
        <a class="text-link" href="pages/shop.php">View all pieces ↗</a>
    </div>

    <?php if (!empty($categoryTiles)): ?>
        <div class="category-strip">
            <?php foreach ($categoryTiles as $category): ?>
                <a
                    class="category-tile"
                    href="pages/shop.php?category=<?= (int)$category['category_id'] ?>"
                >
                    <img
                        src="<?= e($category['image_path']) ?>"
                        alt="<?= e($category['category_name']) ?>"
                        loading="lazy"
                    >
                    <span><?= e($category['category_name']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<section class="home-featured container" id="featured">
    <div class="section-heading reveal">
        <div>
            <span class="eyebrow">THE EDIT</span>
            <h2>Pieces worth keeping</h2>
            <p>Considered essentials selected for your wardrobe.</p>
        </div>
        <a class="text-link" href="pages/shop.php">Shop all products ↗</a>
    </div>

    <?php if (!empty($products)): ?>
        <div class="product-grid">
            <?php foreach ($products as $p): ?>
                <?php $productId = (int)$p['product_id']; ?>

                <article class="product-card reveal">
                    <div class="product-media">
                        <a href="pages/product.php?id=<?= $productId ?>">
                            <?php if (!empty($p['image_path'])): ?>
                                <img
                                    loading="lazy"
                                    src="<?= e($p['image_path']) ?>"
                                    alt="<?= e($p['product_name']) ?>"
                                >
                            <?php endif; ?>
                        </a>

                        <?php if (!empty($p['is_featured'])): ?>
                            <span class="product-badge">Featured</span>
                        <?php endif; ?>

                        <form class="wish-form" action="pages/add_to_wishlist.php" method="post">
                            <input type="hidden" name="product_id" value="<?= $productId ?>">
                            <button type="submit" aria-label="Add to wishlist" title="Add to wishlist">♡</button>
                        </form>
                    </div>

                    <div class="product-info">
                        <span class="category">
                            <?= e($p['category_name'] ?? 'STYLEMATE EDIT') ?>
                        </span>

                        <h3>
                            <a href="pages/product.php?id=<?= $productId ?>">
                                <?= e($p['product_name']) ?>
                            </a>
                        </h3>

                        <span class="price"><?= money_iqd($p['price']) ?></span>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <h2>Your collection is taking shape.</h2>
            <p>Add products to the database and they will appear here.</p>
        </div>
    <?php endif; ?>
</section>

<?php if ($fallbackImage !== null): ?>
    <section class="look-banner container reveal">
        <img src="<?= e($fallbackImage) ?>" alt="Complete your look" loading="lazy">

        <div class="look-banner-copy">
            <span class="eyebrow">THE COMPLETE LOOK</span>
            <h2>One piece.<br>More possibilities.</h2>
            <p>Start with a piece you love, then build a look around it with our Outfit Builder.</p>
            <a class="btn" href="outfits/builder.php">Build your outfit ↗</a>
        </div>
    </section>
<?php endif; ?>

<section class="brand-note reveal">
    <span class="eyebrow">STYLEMATE PHILOSOPHY</span>
    <p>“Your wardrobe should work for you — not the other way around.”</p>
</section>

<script>
(() => {
    const slider = document.querySelector('[data-hero-slider]');

    if (!slider) return;

    const images = [...slider.querySelectorAll('img')];
    const dots = [...document.querySelectorAll('[data-hero-dots] button')];
    const counter = slider.querySelector('.hero-index');

    if (!images.length) return;

    let currentIndex = 0;

    function showSlide(index) {
        currentIndex = index;

        images.forEach((image, i) => {
            image.classList.toggle('active', i === currentIndex);
        });

        dots.forEach((dot, i) => {
            dot.classList.toggle('active', i === currentIndex);
        });

        if (counter) {
            const current = String(currentIndex + 1).padStart(2, '0');
            const total = String(images.length).padStart(2, '0');
            counter.textContent = `${current} / ${total}`;
        }
    }

    dots.forEach((dot, index) => {
        dot.addEventListener('click', () => showSlide(index));
    });

    if (images.length > 1) {
        setInterval(() => {
            showSlide((currentIndex + 1) % images.length);
        }, 5500);
    }
})();
</script>

<?php page_footer(''); ?>
