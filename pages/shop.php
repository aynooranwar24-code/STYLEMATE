
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$basePath = '../';
$page_title = 'Shop the Collection';

// Read and validate filters
$search = trim((string)($_GET['search'] ?? ''));
$category = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT);
$category = ($category && $category > 0) ? $category : 0;

$allowedSorts = ['newest', 'price_low', 'price_high', 'name'];
$sort = (string)($_GET['sort'] ?? 'newest');

if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'newest';
}

// Sorting options
$sortOptions = [
    'newest'     => 'p.created_at DESC, p.product_id DESC',
    'price_low'  => 'p.price ASC, p.product_id DESC',
    'price_high' => 'p.price DESC, p.product_id DESC',
    'name'       => 'p.product_name ASC'
];

$orderBy = $sortOptions[$sort];

// Get categories
$cats = [];

$categoryResult = $conn->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name ASC
");

if ($categoryResult) {
    $cats = $categoryResult->fetch_all(MYSQLI_ASSOC);
}

// Build product search query
$sql = "
    SELECT
        p.product_id,
        p.product_name,
        p.description,
        p.price,
        p.is_featured,
        c.category_name
    FROM products p
    LEFT JOIN categories c
        ON c.category_id = p.category_id
    WHERE 1 = 1
";

$params = [];
$types = '';

// Search product name, description and category
if ($search !== '') {
    $sql .= "
        AND (
            p.product_name LIKE ?
            OR p.description LIKE ?
            OR c.category_name LIKE ?
        )
    ";

    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;

    $types .= 'sss';
}

// Category filter
if ($category > 0) {
    $sql .= " AND p.category_id = ?";

    $params[] = $category;
    $types .= 'i';
}

// Sort products
$sql .= " ORDER BY " . $orderBy;

$products = [];
$searchError = false;

$stmt = $conn->prepare($sql);

if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }

    if ($stmt->execute()) {
        $result = $stmt->get_result();
        $products = $result->fetch_all(MYSQLI_ASSOC);
    } else {
        $searchError = true;
        error_log('STYLEMATE shop query error: ' . $stmt->error);
    }

    $stmt->close();
} else {
    $searchError = true;
    error_log('STYLEMATE shop prepare error: ' . $conn->error);
}

page_header('Shop the Collection', $basePath, 'shop-page');
?>

<style>
.shop-heading {
    background: #f7f4ee;
    padding: 55px 0;
}

.shop-heading .container {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
}

.shop-heading h1 {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: clamp(34px, 5vw, 52px);
    font-weight: 500;
    margin: 12px 0;
    color: #292720;
}

.shop-heading p {
    color: #777166;
    margin: 0;
}

.shop-heading .eyebrow {
    color: #a18c70;
    font-size: 10px;
    letter-spacing: 2px;
    font-weight: 600;
}

.shop-layout {
    display: grid;
    grid-template-columns: 235px minmax(0, 1fr);
    gap: 35px;
    padding-top: 45px;
    padding-bottom: 70px;
}

.filter-panel {
    align-self: start;
    background: #fff;
    border: 1px solid #eee9e1;
    padding: 24px;
}

.filter-panel h3 {
    font-family: 'Playfair Display', Georgia, serif;
    font-size: 22px;
    font-weight: 500;
    margin: 0 0 25px;
}

.filter-group {
    margin-bottom: 20px;
}

.filter-group label {
    display: block;
    margin-bottom: 9px;
    font-size: 12px;
    font-weight: 600;
    color: #51483d;
}

.filter-group input,
.filter-group select {
    width: 100%;
    min-height: 43px;
    padding: 10px 12px;
    border: 1px solid #e5dfd5;
    background: #fff;
    color: #39352e;
    font: inherit;
    font-size: 12px;
    box-sizing: border-box;
}

.filter-panel .btn {
    width: 100%;
    margin-top: 5px;
}

.filter-panel .text-link {
    display: block;
    margin-top: 15px;
    text-align: center;
    color: #8d795e;
    font-size: 12px;
    text-decoration: none;
}

.shop-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
    padding-bottom: 15px;
    border-bottom: 1px solid #eee9e1;
    color: #777166;
    font-size: 11px;
}

.shop-toolbar span:last-child {
    letter-spacing: 1.3px;
}

.shop-search-message {
    margin-bottom: 20px;
    padding: 13px 16px;
    background: #f8f6f1;
    color: #655c50;
    font-size: 13px;
}

.shop-search-message strong {
    color: #292720;
}

.shop-error {
    padding: 18px;
    background: #fff0ef;
    color: #a12b25;
    border: 1px solid #edc8c4;
}

@media (max-width: 850px) {
    .shop-layout {
        grid-template-columns: 200px minmax(0, 1fr);
        gap: 20px;
    }
}

@media (max-width: 650px) {
    .shop-heading {
        padding: 38px 0;
    }

    .shop-heading .container {
        align-items: flex-start;
        flex-direction: column;
    }

    .shop-layout {
        grid-template-columns: 1fr;
        padding-top: 25px;
    }

    .filter-panel {
        padding: 20px;
    }

    .shop-toolbar {
        font-size: 10px;
    }
}
</style>

<section class="shop-heading">
    <div class="container">
        <div>
            <span class="eyebrow">THE STYLEMATE COLLECTION</span>
            <h1>Shop the pieces.</h1>
            <p>Find your next favourite, one thoughtful piece at a time.</p>
        </div>

        <span class="eyebrow">
            <?= count($products) ?> PRODUCTS
        </span>
    </div>
</section>

<div class="container shop-layout">

    <aside class="filter-panel">

        <h3>Refine your edit</h3>

        <form method="get" action="shop.php">

            <div class="filter-group">
                <label for="filter-search">Search</label>

                <input
                    type="search"
                    id="filter-search"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Search products..."
                >
            </div>

            <div class="filter-group">
                <label for="filter-category">Category</label>

                <select id="filter-category" name="category">
                    <option value="">All categories</option>

                    <?php foreach ($cats as $c): ?>
                        <option
                            value="<?= (int)$c['category_id'] ?>"
                            <?= $category === (int)$c['category_id'] ? 'selected' : '' ?>
                        >
                            <?= e($c['category_name']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="filter-group">
                <label for="filter-sort">Sort by</label>

                <select id="filter-sort" name="sort">
                    <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>
                        Latest
                    </option>

                    <option value="price_low" <?= $sort === 'price_low' ? 'selected' : '' ?>>
                        Price: low to high
                    </option>

                    <option value="price_high" <?= $sort === 'price_high' ? 'selected' : '' ?>>
                        Price: high to low
                    </option>

                    <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>
                        Name
                    </option>
                </select>
            </div>

            <button class="btn btn-small" type="submit">
                APPLY FILTERS
            </button>

            <a class="text-link" href="shop.php">
                Reset all filters
            </a>

        </form>

    </aside>

    <section>

        <div class="shop-toolbar">
            <span><?= count($products) ?> pieces found</span>
            <span>CURATED FOR EVERYDAY</span>
        </div>

        <?php if ($search !== '' && !$searchError): ?>
            <div class="shop-search-message">
                Search results for:
                <strong><?= e($search) ?></strong>
            </div>
        <?php endif; ?>

        <?php if ($searchError): ?>

            <div class="shop-error">
                Something went wrong while loading products. Please try again.
            </div>

        <?php elseif (!empty($products)): ?>

            <div class="product-grid">

                <?php foreach ($products as $p): ?>

                    <?php
                    $productId = (int)$p['product_id'];
                    $image = product_image($conn, $productId);
                    ?>

                    <article class="product-card reveal">

                        <div class="product-media">

                            <a href="product.php?id=<?= $productId ?>">
                                <img
                                    loading="lazy"
                                    src="../<?= e($image) ?>"
                                    alt="<?= e($p['product_name']) ?>"
                                >
                            </a>

                            <?php if (!empty($p['is_featured'])): ?>
                                <span class="product-badge">Featured</span>
                            <?php endif; ?>

                            <form
                                class="wish-form"
                                action="add_to_wishlist.php"
                                method="post"
                            >
                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="<?= $productId ?>"
                                >

                                <button type="submit" aria-label="Add to wishlist">
                                    ♡
                                </button>
                            </form>

                        </div>

                        <div class="product-info">

                            <span class="category">
                                <?= e($p['category_name'] ?? 'Collection') ?>
                            </span>

                            <h3>
                                <a href="product.php?id=<?= $productId ?>">
                                    <?= e($p['product_name']) ?>
                                </a>
                            </h3>

                            <span class="price">
                                <?= money_iqd($p['price']) ?>
                            </span>

                            <div class="product-actions">
                                <a
                                    class="btn btn-small btn-outline"
                                    href="product.php?id=<?= $productId ?>"
                                >
                                    View piece
                                </a>
                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">

                <div class="empty-icon">⌕</div>

                <h2>
                    <?= $search !== '' ? 'No matching pieces found' : 'No pieces found' ?>
                </h2>

                <p>
                    Try another search or clear your filters to explore the collection.
                </p>

                <a class="btn" href="shop.php">
                    VIEW ALL PRODUCTS
                </a>

            </div>

        <?php endif; ?>

    </section>

</div>

<?php page_footer($basePath); ?>
