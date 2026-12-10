<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$basePath = '../';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$id = (int)$id;

if ($id < 1) {
    http_response_code(404);
    page_header('Product Not Found', $basePath);

    echo '
        <section class="container empty-state">
            <h2>Piece not found</h2>
            <a class="btn" href="shop.php">Back to shop</a>
        </section>
    ';

    page_footer($basePath);
    exit;
}

$stmt = $conn->prepare("
    SELECT
        p.product_id,
        p.product_name,
        p.description,
        p.price,
        p.category_id,
        c.category_name,
        b.brand_name
    FROM products p
    LEFT JOIN categories c
        ON c.category_id = p.category_id
    LEFT JOIN brands b
        ON b.brand_id = p.brand_id
    WHERE p.product_id = ?
    LIMIT 1
");

if (!$stmt) {
    http_response_code(500);
    exit('Could not load this product.');
}

$stmt->bind_param('i', $id);
$stmt->execute();

$product = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$product) {
    http_response_code(404);
    page_header('Product Not Found', $basePath);

    echo '
        <section class="container empty-state">
            <h2>Piece not found</h2>
            <a class="btn" href="shop.php">Back to shop</a>
        </section>
    ';

    page_footer($basePath);
    exit;
}

$img = product_image($conn, $id);

$vstmt = $conn->prepare("
    SELECT
        pv.variant_id,
        pv.stock_quantity,
        s.size_name,
        cl.color_name
    FROM productvariants pv
    LEFT JOIN sizes s
        ON s.size_id = pv.size_id
    LEFT JOIN colors cl
        ON cl.color_id = pv.color_id
    WHERE pv.product_id = ?
    ORDER BY pv.variant_id ASC
");

if (!$vstmt) {
    http_response_code(500);
    exit('Could not load product options.');
}

$vstmt->bind_param('i', $id);
$vstmt->execute();

$variants = $vstmt->get_result()->fetch_all(MYSQLI_ASSOC);
$vstmt->close();

$totalStock = 0;
$availableVariants = [];

foreach ($variants as $variant) {
    $stock = max(0, (int)$variant['stock_quantity']);
    $totalStock += $stock;

    if ($stock > 0) {
        $availableVariants[] = $variant;
    }
}

page_header($product['product_name'], $basePath, 'product-page');
?>

<style>
.product-option-note {
    margin: 12px 0;
    color: #777;
    font-size: 13px;
    line-height: 1.6;
}

.product-stock-note {
    font-size: 13px;
    color: #806b55;
    margin-top: 10px;
}

.product-out-of-stock {
    padding: 14px;
    background: #f7f5f1;
    color: #806b55;
    margin: 18px 0;
    font-size: 14px;
}

.detail-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 22px;
}

.detail-actions form {
    margin: 0;
}

.detail-actions button {
    min-height: 48px;
}

@media(max-width: 600px) {
    .detail-actions {
        flex-direction: column;
    }

    .detail-actions form,
    .detail-actions button {
        width: 100%;
    }
}
</style>

<section class="container product-detail">

    <div class="detail-image reveal">
        <img
            src="../<?= e($img) ?>"
            alt="<?= e($product['product_name']) ?>"
        >
    </div>

    <div class="detail-copy reveal">

        <span class="eyebrow">
            <?= e($product['category_name'] ?? 'STYLEMATE COLLECTION') ?>
        </span>

        <h1><?= e($product['product_name']) ?></h1>

        <?php if (!empty($product['brand_name'])): ?>
            <p class="form-note"><?= e($product['brand_name']) ?></p>
        <?php endif; ?>

        <div class="detail-price">
            <?= money_iqd($product['price']) ?>
        </div>

        <?php if (!empty($product['description'])): ?>
            <p class="detail-description">
                <?= nl2br(e($product['description'])) ?>
            </p>
        <?php endif; ?>

        <?php if ($availableVariants): ?>

            <form action="add_to_cart.php" method="POST">

                <input
                    type="hidden"
                    name="product_id"
                    value="<?= (int)$product['product_id'] ?>"
                >

                <div class="variant-selects">

                    <div class="field">
                        <label for="variant">Choose Size / Colour *</label>

                        <select
                            id="variant"
                            name="variant_id"
                            required
                        >
                            <option value="">Choose an available option</option>

                            <?php foreach ($availableVariants as $variant): ?>
                                <?php
                                $labelParts = [];

                                if (!empty($variant['size_name'])) {
                                    $labelParts[] = $variant['size_name'];
                                }

                                if (!empty($variant['color_name'])) {
                                    $labelParts[] = $variant['color_name'];
                                }

                                $label = $labelParts
                                    ? implode(' / ', $labelParts)
                                    : 'Option ' . (int)$variant['variant_id'];
                                ?>

                                <option value="<?= (int)$variant['variant_id'] ?>">
                                    <?= e($label) ?>
                                    — <?= (int)$variant['stock_quantity'] ?> available
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="field">
                        <label for="available_stock">Availability</label>

                        <input
                            id="available_stock"
                            type="text"
                            value="<?= (int)$totalStock ?> in stock"
                            readonly
                        >
                    </div>

                </div>

                <div class="quantity-row">
                    <label for="quantity">Quantity</label>

                    <input
                        id="quantity"
                        type="number"
                        name="quantity"
                        value="1"
                        min="1"
                        max="10"
                        required
                    >
                </div>

                <div class="detail-actions">
                    <button class="btn" type="submit">
                        Add to bag ↗
                    </button>
                </div>

            </form>

        <?php else: ?>

            <div class="product-out-of-stock">
                This product is currently unavailable.
            </div>

        <?php endif; ?>

        <form action="add_to_wishlist.php" method="POST">
            <input
                type="hidden"
                name="product_id"
                value="<?= (int)$product['product_id'] ?>"
            >

            <button
                class="btn btn-outline"
                type="submit"
                style="margin-top:12px"
            >
                ♡ Save piece
            </button>
        </form>

        <p class="form-note" style="margin-top:25px">
            Thoughtfully selected. Easy to style. Made to be yours.
        </p>

    </div>

</section>

<?php
$relatedRows = [];

if (!empty($product['category_id'])) {
    $related = $conn->prepare("
        SELECT
            product_id,
            product_name,
            price
        FROM products
        WHERE category_id = ?
          AND product_id <> ?
        ORDER BY is_featured DESC, product_id DESC
        LIMIT 4
    ");

    if ($related) {
        $categoryId = (int)$product['category_id'];

        $related->bind_param('ii', $categoryId, $id);
        $related->execute();

        $relatedRows = $related->get_result()->fetch_all(MYSQLI_ASSOC);
        $related->close();
    }
}
?>

<?php if ($relatedRows): ?>

    <section class="container" style="padding-bottom:60px">

        <div class="section-heading">
            <div>
                <span class="eyebrow">YOU MAY ALSO LIKE</span>
                <h2>Complete the look</h2>
            </div>

            <a class="text-link" href="shop.php">
                Explore more ↗
            </a>
        </div>

        <div class="product-grid">

            <?php foreach ($relatedRows as $relatedProduct): ?>
                <article class="product-card">

                    <a
                        class="product-media"
                        href="product.php?id=<?= (int)$relatedProduct['product_id'] ?>"
                    >
                        <img
                            loading="lazy"
                            src="../<?= e(product_image(
                                $conn,
                                (int)$relatedProduct['product_id']
                            )) ?>"
                            alt="<?= e($relatedProduct['product_name']) ?>"
                        >
                    </a>

                    <div class="product-info">
                        <h3><?= e($relatedProduct['product_name']) ?></h3>

                        <span class="price">
                            <?= money_iqd($relatedProduct['price']) ?>
                        </span>
                    </div>

                </article>
            <?php endforeach; ?>

        </div>

    </section>

<?php endif; ?>

<?php page_footer($basePath); ?>