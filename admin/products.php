<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$basePath = '../';
$errorMessage = '';
$successMessage = '';

$csrfToken = csrf_token();

/*
|--------------------------------------------------------------------------
| Upload product image
|--------------------------------------------------------------------------
*/

function stylemate_upload_product_image(array $file): ?string
{
    if (
        !isset($file['error']) ||
        $file['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('The image upload failed.');
    }

    if ((int)$file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('The image must be smaller than 5 MB.');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Invalid image upload.');
    }

    $imageInfo = getimagesize($file['tmp_name']);

    if ($imageInfo === false) {
        throw new RuntimeException('Please upload a valid image.');
    }

    $mime = $imageInfo['mime'] ?? '';

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Only JPG, PNG and WEBP images are allowed.');
    }

    $directory = __DIR__ . '/../assets/images/products';

    if (
        !is_dir($directory) &&
        !mkdir($directory, 0755, true) &&
        !is_dir($directory)
    ) {
        throw new RuntimeException('Could not create the product image folder.');
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $destination = $directory . '/' . $fileName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Could not save the uploaded image.');
    }

    return 'assets/images/products/' . $fileName;
}

/*
|--------------------------------------------------------------------------
| Handle product and variant forms
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!csrf_is_valid(is_string($token) ? $token : null)) {
        $errorMessage = 'Your session expired. Please refresh the page and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        try {
            if ($action === 'save_product') {
                $productId = (int)($_POST['product_id'] ?? 0);
                $name = trim((string)($_POST['product_name'] ?? ''));
                $description = trim((string)($_POST['description'] ?? ''));
                $priceInput = trim((string)($_POST['price'] ?? ''));
                $categoryId = (int)($_POST['category_id'] ?? 0);
                $brandId = (int)($_POST['brand_id'] ?? 0);
                $featured = isset($_POST['is_featured']) ? 1 : 0;

                if (
                    $name === '' ||
                    strlen($name) > 200 ||
                    $priceInput === '' ||
                    !is_numeric($priceInput) ||
                    (float)$priceInput < 0 ||
                    $categoryId < 1 ||
                    $brandId < 1
                ) {
                    throw new RuntimeException(
                        'Enter a valid product name, price, category and brand.'
                    );
                }

                if (strlen($description) > 10000) {
                    throw new RuntimeException('The product description is too long.');
                }

                $price = (float)$priceInput;

                $imagePath = null;

                if (isset($_FILES['product_image'])) {
                    $imagePath = stylemate_upload_product_image(
                        $_FILES['product_image']
                    );
                }

                $conn->begin_transaction();

                if ($productId > 0) {
                    $check = $conn->prepare("
                        SELECT product_id
                        FROM products
                        WHERE product_id = ?
                        LIMIT 1
                        FOR UPDATE
                    ");

                    if (!$check) {
                        throw new RuntimeException('Could not find this product.');
                    }

                    $check->bind_param('i', $productId);
                    $check->execute();

                    $exists = $check->get_result()->fetch_assoc();
                    $check->close();

                    if (!$exists) {
                        throw new RuntimeException('Product not found.');
                    }

                    $stmt = $conn->prepare("
                        UPDATE products
                        SET
                            product_name = ?,
                            description = ?,
                            price = ?,
                            category_id = ?,
                            brand_id = ?,
                            is_featured = ?
                        WHERE product_id = ?
                    ");

                    if (!$stmt) {
                        throw new RuntimeException('Could not prepare product update.');
                    }

                    $stmt->bind_param(
                        'ssdiiii',
                        $name,
                        $description,
                        $price,
                        $categoryId,
                        $brandId,
                        $featured,
                        $productId
                    );

                    if (!$stmt->execute()) {
                        throw new RuntimeException('Could not update this product.');
                    }

                    $stmt->close();

                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO products (
                            product_name,
                            description,
                            price,
                            category_id,
                            brand_id,
                            is_featured
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    if (!$stmt) {
                        throw new RuntimeException('Could not prepare product creation.');
                    }

                    $stmt->bind_param(
                        'ssdiii',
                        $name,
                        $description,
                        $price,
                        $categoryId,
                        $brandId,
                        $featured
                    );

                    if (!$stmt->execute()) {
                        throw new RuntimeException('Could not create this product.');
                    }

                    $productId = (int)$conn->insert_id;
                    $stmt->close();
                }

                if ($imagePath !== null) {
                    $deleteImages = $conn->prepare("
                        DELETE FROM productimages
                        WHERE product_id = ?
                    ");

                    if (!$deleteImages) {
                        throw new RuntimeException('Could not update product image.');
                    }

                    $deleteImages->bind_param('i', $productId);
                    $deleteImages->execute();
                    $deleteImages->close();

                    $imageStmt = $conn->prepare("
                        INSERT INTO productimages (product_id, image_url)
                        VALUES (?, ?)
                    ");

                    if (!$imageStmt) {
                        throw new RuntimeException('Could not save product image.');
                    }

                    $imageStmt->bind_param('is', $productId, $imagePath);

                    if (!$imageStmt->execute()) {
                        throw new RuntimeException('Could not save product image.');
                    }

                    $imageStmt->close();
                }

                $conn->commit();

                flash_set('Product saved successfully.');
                redirect_to('products.php?edit=' . $productId);

            } elseif ($action === 'save_variant') {
                $productId = (int)($_POST['product_id'] ?? 0);
                $sizeId = (int)($_POST['size_id'] ?? 0);
                $colorId = (int)($_POST['color_id'] ?? 0);
                $stock = filter_var(
                    $_POST['stock_quantity'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (
                    $productId < 1 ||
                    $sizeId < 1 ||
                    $colorId < 1 ||
                    $stock === false ||
                    $stock === null ||
                    $stock < 0 ||
                    $stock > 100000
                ) {
                    throw new RuntimeException('Enter valid size, colour and stock values.');
                }

                $productCheck = $conn->prepare("
                    SELECT product_id
                    FROM products
                    WHERE product_id = ?
                    LIMIT 1
                ");

                if (!$productCheck) {
                    throw new RuntimeException('Could not verify this product.');
                }

                $productCheck->bind_param('i', $productId);
                $productCheck->execute();

                $productExists = $productCheck->get_result()->fetch_assoc();
                $productCheck->close();

                if (!$productExists) {
                    throw new RuntimeException('Product not found.');
                }

                $stmt = $conn->prepare("
                    SELECT variant_id
                    FROM productvariants
                    WHERE product_id = ?
                      AND size_id = ?
                      AND color_id = ?
                    LIMIT 1
                ");

                if (!$stmt) {
                    throw new RuntimeException('Could not check product options.');
                }

                $stmt->bind_param('iii', $productId, $sizeId, $colorId);
                $stmt->execute();

                $existingVariant = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($existingVariant) {
                    $variantId = (int)$existingVariant['variant_id'];

                    $stmt = $conn->prepare("
                        UPDATE productvariants
                        SET stock_quantity = ?
                        WHERE variant_id = ?
                    ");

                    if (!$stmt) {
                        throw new RuntimeException('Could not update product stock.');
                    }

                    $stmt->bind_param('ii', $stock, $variantId);

                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO productvariants (
                            product_id,
                            size_id,
                            color_id,
                            stock_quantity
                        )
                        VALUES (?, ?, ?, ?)
                    ");

                    if (!$stmt) {
                        throw new RuntimeException('Could not create product option.');
                    }

                    $stmt->bind_param(
                        'iiii',
                        $productId,
                        $sizeId,
                        $colorId,
                        $stock
                    );
                }

                if (!$stmt->execute()) {
                    $stmt->close();
                    throw new RuntimeException('Could not save this product option.');
                }

                $stmt->close();

                flash_set('Product option and stock saved successfully.');
                redirect_to('products.php?edit=' . $productId);

            } else {
                throw new RuntimeException('Invalid admin action.');
            }

        } catch (Throwable $e) {
            try {
                $conn->rollback();
            } catch (Throwable $ignored) {
            }

            error_log('STYLEMATE admin product error: ' . $e->getMessage());

            $errorMessage = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Could not save the product. Please try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load dropdown options
|--------------------------------------------------------------------------
*/

$categories = [];
$brands = [];
$sizes = [];
$colors = [];

$result = $conn->query("
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name
");

if ($result) {
    $categories = $result->fetch_all(MYSQLI_ASSOC);
}

$result = $conn->query("
    SELECT brand_id, brand_name
    FROM brands
    ORDER BY brand_name
");

if ($result) {
    $brands = $result->fetch_all(MYSQLI_ASSOC);
}

$result = $conn->query("
    SELECT size_id, size_name
    FROM sizes
    ORDER BY size_id
");

if ($result) {
    $sizes = $result->fetch_all(MYSQLI_ASSOC);
}

$result = $conn->query("
    SELECT color_id, color_name
    FROM colors
    ORDER BY color_name
");

if ($result) {
    $colors = $result->fetch_all(MYSQLI_ASSOC);
}

/*
|--------------------------------------------------------------------------
| Load selected product for editing
|--------------------------------------------------------------------------
*/

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editId = (int)$editId;

$editProduct = null;
$productVariants = [];

if ($editId > 0) {
    $stmt = $conn->prepare("
        SELECT
            p.product_id,
            p.product_name,
            p.description,
            p.price,
            p.category_id,
            p.brand_id,
            p.is_featured,
            (
                SELECT pi.image_url
                FROM productimages pi
                WHERE pi.product_id = p.product_id
                ORDER BY pi.image_id ASC
                LIMIT 1
            ) AS image_url
        FROM products p
        WHERE p.product_id = ?
        LIMIT 1
    ");

    if ($stmt) {
        $stmt->bind_param('i', $editId);
        $stmt->execute();

        $editProduct = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }

    if ($editProduct) {
        $stmt = $conn->prepare("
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
            ORDER BY s.size_id, cl.color_name
        ");

        if ($stmt) {
            $stmt->bind_param('i', $editId);
            $stmt->execute();

            $productVariants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    }
}

/*
|--------------------------------------------------------------------------
| Product list
|--------------------------------------------------------------------------
*/

$products = [];

$result = $conn->query("
    SELECT
        p.product_id,
        p.product_name,
        p.price,
        p.is_featured,
        c.category_name,
        b.brand_name,
        (
            SELECT pi.image_url
            FROM productimages pi
            WHERE pi.product_id = p.product_id
            ORDER BY pi.image_id ASC
            LIMIT 1
        ) AS image_url,
        (
            SELECT COALESCE(SUM(pv.stock_quantity), 0)
            FROM productvariants pv
            WHERE pv.product_id = p.product_id
        ) AS total_stock
    FROM products p
    LEFT JOIN categories c
        ON c.category_id = p.category_id
    LEFT JOIN brands b
        ON b.brand_id = p.brand_id
    ORDER BY p.product_id DESC
");

if ($result) {
    $products = $result->fetch_all(MYSQLI_ASSOC);
}

page_header('Manage Products', $basePath, 'admin-page');
?>

<style>
.admin-products-page {
    padding: 50px 0 80px;
}

.admin-products-heading {
    margin-bottom: 28px;
}

.admin-products-heading h1 {
    font-family: Georgia, serif;
    font-size: 42px;
    font-weight: 500;
    margin: 8px 0;
}

.admin-products-heading p {
    color: #777;
}

.admin-product-panel {
    background: #fff;
    border: 1px solid #e9e4dc;
    padding: 28px;
    margin: 25px 0;
}

.admin-product-panel h2 {
    font-family: Georgia, serif;
    font-weight: 500;
    font-size: 25px;
    margin: 0 0 22px;
}

.admin-product-form {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
}

.admin-product-form .field {
    margin: 0;
}

.admin-product-form .full {
    grid-column: 1 / -1;
}

.admin-product-form label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 7px;
}

.admin-product-form input,
.admin-product-form select,
.admin-product-form textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 12px 13px;
    border: 1px solid #ded8cf;
    background: #fff;
    font: inherit;
}

.admin-product-form textarea {
    min-height: 110px;
    resize: vertical;
}

.admin-product-form .check-field {
    display: flex;
    align-items: center;
    gap: 10px;
}

.admin-product-form .check-field input {
    width: auto;
}

.admin-product-form button {
    grid-column: 1 / -1;
    justify-self: start;
}

.admin-product-preview {
    width: 90px;
    height: 110px;
    object-fit: cover;
    background: #f5f0e9;
    margin-bottom: 12px;
}

.admin-products-table-wrap {
    overflow-x: auto;
    background: #fff;
    border: 1px solid #e9e4dc;
}

.admin-products-table {
    width: 100%;
    min-width: 800px;
    border-collapse: collapse;
}

.admin-products-table th,
.admin-products-table td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid #eeeae4;
    font-size: 13px;
    vertical-align: middle;
}

.admin-products-table th {
    background: #f7f5f1;
    color: #777;
    font-size: 11px;
    letter-spacing: .6px;
    text-transform: uppercase;
}

.admin-product-thumb {
    width: 55px;
    height: 65px;
    object-fit: cover;
    background: #f5f0e9;
}

.admin-product-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.admin-product-actions a {
    color: #806b55;
    text-decoration: none;
    font-weight: 600;
}

.admin-variant-table {
    width: 100%;
    border-collapse: collapse;
}

.admin-variant-table th,
.admin-variant-table td {
    padding: 11px;
    border-bottom: 1px solid #eeeae4;
    text-align: left;
    font-size: 13px;
}

.admin-message {
    padding: 14px;
    margin-bottom: 18px;
    font-size: 14px;
}

.admin-message.error {
    background: #fff0ef;
    border: 1px solid #edc8c4;
    color: #a12b25;
}

.admin-current-image {
    display: block;
    color: #777;
    font-size: 12px;
    margin-bottom: 8px;
}

@media(max-width: 650px) {
    .admin-product-form {
        grid-template-columns: 1fr;
    }

    .admin-product-form .full,
    .admin-product-form button {
        grid-column: auto;
    }

    .admin-product-panel {
        padding: 20px;
    }

    .admin-products-heading h1 {
        font-size: 32px;
    }
}
</style>

<section class="admin-products-page">
    <div class="container">

        <div class="admin-products-heading">
            <span class="eyebrow">STORE MANAGEMENT</span>
            <h1>Products</h1>
            <p>Add products, update prices, manage images and control stock.</p>
        </div>

        <div class="admin-quick-links" style="margin-bottom:22px">
            <a class="btn btn-outline" href="dashboard.php">Dashboard</a>
            <a class="btn btn-outline" href="orders.php">Manage Orders</a>
        </div>

        <?php if ($errorMessage): ?>
            <div class="admin-message error">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <section class="admin-product-panel">

            <h2>
                <?= $editProduct ? 'Edit Product' : 'Add New Product' ?>
            </h2>

            <?php if ($editProduct && !empty($editProduct['image_url'])): ?>
                <img
                    class="admin-product-preview"
                    src="../<?= e($editProduct['image_url']) ?>"
                    alt="<?= e($editProduct['product_name']) ?>"
                >
                <span class="admin-current-image">Current product image</span>
            <?php endif; ?>

            <form
                method="POST"
                enctype="multipart/form-data"
                class="admin-product-form"
            >

                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="action" value="save_product">

                <input
                    type="hidden"
                    name="product_id"
                    value="<?= (int)($editProduct['product_id'] ?? 0) ?>"
                >

                <div class="field">
                    <label for="product_name">Product Name *</label>
                    <input
                        id="product_name"
                        name="product_name"
                        maxlength="200"
                        value="<?= e($editProduct['product_name'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="price">Price (IQD) *</label>
                    <input
                        id="price"
                        type="number"
                        name="price"
                        min="0"
                        step="0.01"
                        value="<?= e($editProduct['price'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="category_id">Category *</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Select category</option>

                        <?php foreach ($categories as $category): ?>
                            <option
                                value="<?= (int)$category['category_id'] ?>"
                                <?= (int)($editProduct['category_id'] ?? 0) === (int)$category['category_id']
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= e($category['category_name']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="field">
                    <label for="brand_id">Brand *</label>
                    <select id="brand_id" name="brand_id" required>
                        <option value="">Select brand</option>

                        <?php foreach ($brands as $brand): ?>
                            <option
                                value="<?= (int)$brand['brand_id'] ?>"
                                <?= (int)($editProduct['brand_id'] ?? 0) === (int)$brand['brand_id']
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= e($brand['brand_name']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="field full">
                    <label for="description">Description</label>
                    <textarea
                        id="description"
                        name="description"
                        maxlength="10000"
                    ><?= e($editProduct['description'] ?? '') ?></textarea>
                </div>

                <div class="field full">
                    <label for="product_image">
                        Product Image (JPG, PNG or WEBP — max 5 MB)
                    </label>
                    <input
                        type="file"
                        id="product_image"
                        name="product_image"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >
                </div>

                <label class="check-field full">
                    <input
                        type="checkbox"
                        name="is_featured"
                        value="1"
                        <?= !empty($editProduct['is_featured']) ? 'checked' : '' ?>
                    >
                    Featured product
                </label>

                <button class="btn" type="submit">
                    <?= $editProduct ? 'SAVE PRODUCT CHANGES' : 'CREATE PRODUCT' ?>
                </button>

                <?php if ($editProduct): ?>
                    <a class="text-link" href="products.php">
                        Cancel editing
                    </a>
                <?php endif; ?>

            </form>

        </section>

        <?php if ($editProduct): ?>

            <section class="admin-product-panel">

                <h2>Manage Size, Colour and Stock</h2>

                <form method="POST" class="admin-product-form">

                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="save_variant">
                    <input
                        type="hidden"
                        name="product_id"
                        value="<?= (int)$editProduct['product_id'] ?>"
                    >

                    <div class="field">
                        <label for="size_id">Size *</label>
                        <select id="size_id" name="size_id" required>
                            <option value="">Select size</option>

                            <?php foreach ($sizes as $size): ?>
                                <option value="<?= (int)$size['size_id'] ?>">
                                    <?= e($size['size_name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="field">
                        <label for="color_id">Colour *</label>
                        <select id="color_id" name="color_id" required>
                            <option value="">Select colour</option>

                            <?php foreach ($colors as $color): ?>
                                <option value="<?= (int)$color['color_id'] ?>">
                                    <?= e($color['color_name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="field">
                        <label for="stock_quantity">Stock Quantity *</label>
                        <input
                            id="stock_quantity"
                            type="number"
                            name="stock_quantity"
                            min="0"
                            max="100000"
                            value="0"
                            required
                        >
                    </div>

                    <button class="btn" type="submit">
                        SAVE PRODUCT OPTION
                    </button>

                </form>

                <h2 style="margin-top:35px">Existing Options</h2>

                <?php if (!$productVariants): ?>

                    <p class="form-note">
                        No size or colour options have been added yet.
                    </p>

                <?php else: ?>

                    <div style="overflow-x:auto">
                        <table class="admin-variant-table">
                            <thead>
                                <tr>
                                    <th>Size</th>
                                    <th>Colour</th>
                                    <th>Stock</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($productVariants as $variant): ?>
                                    <tr>
                                        <td><?= e($variant['size_name'] ?? '—') ?></td>
                                        <td><?= e($variant['color_name'] ?? '—') ?></td>
                                        <td><?= (int)$variant['stock_quantity'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                <?php endif; ?>

            </section>

        <?php endif; ?>

        <section class="admin-product-panel">

            <h2>All Products</h2>

            <?php if (!$products): ?>

                <p class="form-note">No products have been added yet.</p>

            <?php else: ?>

                <div class="admin-products-table-wrap">

                    <table class="admin-products-table">

                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Brand</th>
                                <th>Price</th>
                                <th>Total Stock</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($products as $product): ?>

                                <tr>

                                    <td>
                                        <img
                                            class="admin-product-thumb"
                                            src="../<?= e(
                                                $product['image_url'] ?: 'assets/images/shirt.jpg.jpg'
                                            ) ?>"
                                            alt="<?= e($product['product_name']) ?>"
                                        >
                                    </td>

                                    <td>
                                        <strong><?= e($product['product_name']) ?></strong>

                                        <?php if ((int)$product['is_featured'] === 1): ?>
                                            <small>Featured</small>
                                        <?php endif; ?>
                                    </td>

                                    <td><?= e($product['category_name'] ?? '—') ?></td>

                                    <td><?= e($product['brand_name'] ?? '—') ?></td>

                                    <td><?= money_iqd($product['price']) ?></td>

                                    <td><?= (int)$product['total_stock'] ?></td>

                                    <td>
                                        <div class="admin-product-actions">
                                            <a href="products.php?edit=<?= (int)$product['product_id'] ?>">
                                                Edit
                                            </a>

                                            <a
                                                href="../pages/product.php?id=<?= (int)$product['product_id'] ?>"
                                                target="_blank"
                                                rel="noopener"
                                            >
                                                View
                                            </a>
                                        </div>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    </div>
</section>

<?php page_footer($basePath); ?>
