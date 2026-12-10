
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$basePath = '../';
$page_title = 'Shopping Cart';

if (empty($_SESSION['cart_csrf'])) {
    $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
}

$items = [];
$subtotal = 0;
$totalItems = 0;
$cartError = '';
$hasUnavailableItems = false;

try {
    if (!empty($_SESSION['user_id'])) {

        // Logged-in user's cart
        $userId = (int) $_SESSION['user_id'];

        $stmt = $conn->prepare("
            SELECT cart_id
            FROM carts
            WHERE user_id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not prepare cart query.');
        }

        $stmt->bind_param("i", $userId);
        $stmt->execute();

        $cart = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($cart) {
            $cartId = (int) $cart['cart_id'];

            $stmt = $conn->prepare("
                SELECT
                    ci.cart_item_id,
                    ci.variant_id,
                    ci.quantity,
                    p.product_id,
                    p.product_name,
                    p.price,
                    pv.stock_quantity,
                    s.size_name,
                    c.color_name,
                    (
                        SELECT pi.image_url
                        FROM productimages pi
                        WHERE pi.product_id = p.product_id
                        ORDER BY pi.image_id ASC
                        LIMIT 1
                    ) AS image_url
                FROM cartitems ci
                JOIN productvariants pv
                    ON pv.variant_id = ci.variant_id
                JOIN products p
                    ON p.product_id = pv.product_id
                LEFT JOIN sizes s
                    ON s.size_id = pv.size_id
                LEFT JOIN colors c
                    ON c.color_id = pv.color_id
                WHERE ci.cart_id = ?
                ORDER BY ci.cart_item_id DESC
            ");

            if (!$stmt) {
                throw new RuntimeException('Could not prepare cart items query.');
            }

            $stmt->bind_param("i", $cartId);
            $stmt->execute();

            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $row['cart_item_id'] = (int) $row['cart_item_id'];
                $row['variant_id'] = (int) $row['variant_id'];
                $row['quantity'] = max(1, (int) $row['quantity']);
                $row['stock_quantity'] = max(0, (int) $row['stock_quantity']);
                $row['is_guest'] = false;

                if (
                    $row['stock_quantity'] < 1 ||
                    $row['quantity'] > $row['stock_quantity']
                ) {
                    $hasUnavailableItems = true;
                }

                $items[] = $row;
            }

            $stmt->close();
        }

    } else {

        // Guest user's session cart
        $guestCart = $_SESSION['guest_cart'] ?? [];

        if (is_array($guestCart) && !empty($guestCart)) {

            foreach ($guestCart as $variantId => $quantity) {

                $variantId = (int) $variantId;
                $quantity = (int) $quantity;

                if ($variantId < 1 || $quantity < 1) {
                    unset($_SESSION['guest_cart'][$variantId]);
                    continue;
                }

                $stmt = $conn->prepare("
                    SELECT
                        pv.variant_id,
                        pv.stock_quantity,
                        p.product_id,
                        p.product_name,
                        p.price,
                        s.size_name,
                        c.color_name,
                        (
                            SELECT pi.image_url
                            FROM productimages pi
                            WHERE pi.product_id = p.product_id
                            ORDER BY pi.image_id ASC
                            LIMIT 1
                        ) AS image_url
                    FROM productvariants pv
                    JOIN products p
                        ON p.product_id = pv.product_id
                    LEFT JOIN sizes s
                        ON s.size_id = pv.size_id
                    LEFT JOIN colors c
                        ON c.color_id = pv.color_id
                    WHERE pv.variant_id = ?
                    LIMIT 1
                ");

                if (!$stmt) {
                    throw new RuntimeException('Could not prepare guest cart query.');
                }

                $stmt->bind_param("i", $variantId);
                $stmt->execute();

                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$row) {
                    unset($_SESSION['guest_cart'][$variantId]);
                    continue;
                }

                $row['variant_id'] = (int) $row['variant_id'];
                $row['stock_quantity'] = max(0, (int) $row['stock_quantity']);
                $row['quantity'] = min(
                    $quantity,
                    $row['stock_quantity']
                );
                $row['is_guest'] = true;

                if ($row['quantity'] < 1) {
                    unset($_SESSION['guest_cart'][$variantId]);
                    continue;
                }

                $_SESSION['guest_cart'][$variantId] = $row['quantity'];

                $items[] = $row;
            }
        }
    }

    // Calculate totals
    foreach ($items as $item) {
        $price = (float) $item['price'];
        $quantity = (int) $item['quantity'];

        $subtotal += $price * $quantity;
        $totalItems += $quantity;
    }

} catch (Throwable $e) {
    error_log('STYLEMATE cart error: ' . $e->getMessage());
    $cartError = 'We could not load your cart. Please refresh the page.';
}

require __DIR__ . '/../includes/header.php';
?>

<style>
.cart-page {
    max-width: 1150px;
    margin: 45px auto;
    padding: 0 20px;
}

.cart-heading {
    margin-bottom: 30px;
}

.cart-eyebrow {
    letter-spacing: 3px;
    font-size: 12px;
    color: #9a8069;
}

.cart-title {
    font-family: 'Playfair Display', serif;
    font-size: 38px;
    font-weight: 500;
    margin: 10px 0;
}

.cart-subtitle {
    color: #777;
    font-size: 14px;
}

.cart-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 330px;
    gap: 35px;
    align-items: start;
}

.cart-item {
    display: grid;
    grid-template-columns: 115px minmax(0, 1fr);
    gap: 20px;
    padding: 22px 0;
    border-bottom: 1px solid #e8e1d8;
}

.cart-image {
    width: 115px;
    height: 140px;
    background: #f3eee8;
    overflow: hidden;
}

.cart-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.cart-product-name {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    font-weight: 500;
    margin: 0 0 8px;
}

.cart-product-details {
    color: #777;
    font-size: 13px;
    margin: 5px 0;
}

.cart-product-price {
    margin: 8px 0;
    font-weight: 600;
}

.cart-update-form {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
    flex-wrap: wrap;
}

.cart-update-form input[type="number"] {
    width: 65px;
    padding: 8px;
    border: 1px solid #ddd;
    background: white;
}

.cart-remove-button {
    border: 0;
    background: none;
    color: #9b6557;
    text-decoration: underline;
    cursor: pointer;
    padding: 0;
    font-size: 13px;
}

.cart-summary {
    background: #f8f5f0;
    padding: 25px;
}

.cart-summary h2 {
    font-family: 'Playfair Display', serif;
    font-weight: 500;
}

.cart-summary-row {
    display: flex;
    justify-content: space-between;
    margin: 20px 0;
    gap: 12px;
}

.cart-summary-total {
    display: flex;
    justify-content: space-between;
    border-top: 1px solid #ded5ca;
    padding-top: 18px;
    font-size: 18px;
    gap: 12px;
}

.cart-empty {
    padding: 55px 20px;
    text-align: center;
    background: #f8f5f0;
}

.cart-empty h2 {
    font-family: 'Playfair Display', serif;
}

.cart-empty p {
    color: #777;
}

.cart-warning {
    background: #fff4e8;
    border: 1px solid #ead4bd;
    color: #875d37;
    padding: 13px 15px;
    margin-bottom: 20px;
    font-size: 13px;
}

.cart-error {
    background: #fff0ee;
    color: #a33;
    padding: 15px;
}

.cart-checkout-disabled {
    display: block;
    text-align: center;
    margin-top: 20px;
    padding: 13px;
    background: #c9c0b7;
    color: white;
    cursor: not-allowed;
}

@media (max-width: 850px) {
    .cart-layout {
        grid-template-columns: 1fr;
    }

    .cart-summary {
        width: 100%;
        box-sizing: border-box;
    }
}

@media (max-width: 520px) {
    .cart-page {
        margin: 25px auto;
        padding: 0 14px;
    }

    .cart-title {
        font-size: 30px;
    }

    .cart-item {
        grid-template-columns: 90px minmax(0, 1fr);
        gap: 13px;
    }

    .cart-image {
        width: 90px;
        height: 115px;
    }

    .cart-product-name {
        font-size: 18px;
    }

    .cart-update-form {
        gap: 7px;
    }
}
</style>

<section class="cart-page">

    <div class="cart-heading">
        <p class="cart-eyebrow">YOUR SHOPPING BAG</p>

        <h1 class="cart-title">
            Your Shopping Cart
        </h1>

        <p class="cart-subtitle">
            Review your selected pieces before checkout.
        </p>
    </div>

    <?php if ($cartError): ?>

        <div class="cart-error">
            <?= e($cartError) ?>
        </div>

    <?php elseif (empty($items)): ?>

        <div class="cart-empty">
            <h2>Your cart is waiting for you</h2>

            <p>
                You haven't added any products yet.
            </p>

            <a
                href="shop.php"
                class="btn"
                style="display:inline-block;margin-top:15px;"
            >
                Explore the Collection
            </a>
        </div>

    <?php else: ?>

        <?php if ($hasUnavailableItems): ?>
            <div class="cart-warning">
                Some products have insufficient stock. Please update their
                quantities or remove them before continuing to checkout.
            </div>
        <?php endif; ?>

        <div class="cart-layout">

            <div class="cart-items">

                <?php foreach ($items as $item): ?>

                    <?php
                    $image = trim((string) ($item['image_url'] ?? ''));

                    if (
                        $image !== '' &&
                        !preg_match('~^(https?://|/)~i', $image)
                    ) {
                        $image = '../' . ltrim($image, '/');
                    }

                    $lineTotal = (float) $item['price'] * (int) $item['quantity'];

                    $stock = (int) $item['stock_quantity'];
                    $quantity = (int) $item['quantity'];

                    $outOfStock = $stock < 1;
                    $quantityTooHigh = $quantity > $stock;
                    $needsUpdate = $outOfStock || $quantityTooHigh;
                    ?>

                    <article class="cart-item">

                        <div class="cart-image">

                            <?php if ($image !== ''): ?>

                                <img
                                    src="<?= e($image) ?>"
                                    alt="<?= e($item['product_name']) ?>"
                                    loading="lazy"
                                    onerror="this.style.display='none';"
                                >

                            <?php else: ?>

                                <div style="height:100%;display:grid;place-items:center;color:#999;font-size:12px;">
                                    STYLEMATE
                                </div>

                            <?php endif; ?>

                        </div>

                        <div>

                            <h3 class="cart-product-name">
                                <?= e($item['product_name']) ?>
                            </h3>

                            <p class="cart-product-details">
                                Size:
                                <?= e($item['size_name'] ?? 'One size') ?>

                                &nbsp; | &nbsp;

                                Color:
                                <?= e($item['color_name'] ?? 'Default') ?>
                            </p>

                            <p class="cart-product-price">
                                <?= number_format((float) $item['price'], 0) ?>
                                IQD
                            </p>

                            <?php if ($outOfStock): ?>

                                <p style="color:#b33;font-size:13px;">
                                    Out of stock. Please remove this item.
                                </p>

                            <?php else: ?>

                                <form
                                    action="update_cart.php"
                                    method="post"
                                    class="cart-update-form"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($_SESSION['cart_csrf']) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="variant_id"
                                        value="<?= (int) $item['variant_id'] ?>"
                                    >

                                    <?php if (empty($item['is_guest'])): ?>

                                        <input
                                            type="hidden"
                                            name="cart_item_id"
                                            value="<?= (int) $item['cart_item_id'] ?>"
                                        >

                                    <?php endif; ?>

                                    <label
                                        for="qty-<?= (int) $item['variant_id'] ?>"
                                        style="font-size:13px;"
                                    >
                                        Qty
                                    </label>

                                    <input
                                        id="qty-<?= (int) $item['variant_id'] ?>"
                                        type="number"
                                        name="quantity"
                                        min="1"
                                        max="<?= $stock ?>"
                                        value="<?= min($quantity, $stock) ?>"
                                        required
                                    >

                                    <button type="submit" class="btn">
                                        Update
                                    </button>

                                </form>

                                <?php if ($quantityTooHigh): ?>

                                    <p style="color:#a36a35;font-size:12px;margin-top:7px;">
                                        Only <?= $stock ?> item(s) available.
                                        Update your quantity.
                                    </p>

                                <?php endif; ?>

                            <?php endif; ?>

                            <p style="font-size:13px;color:#777;margin-top:10px;">
                                Subtotal:
                                <?= number_format($lineTotal, 0) ?>
                                IQD
                            </p>

                            <form
                                action="remove_cart_item.php"
                                method="post"
                                style="margin-top:8px;"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['cart_csrf']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="variant_id"
                                    value="<?= (int) $item['variant_id'] ?>"
                                >

                                <?php if (empty($item['is_guest'])): ?>

                                    <input
                                        type="hidden"
                                        name="cart_item_id"
                                        value="<?= (int) $item['cart_item_id'] ?>"
                                    >

                                <?php endif; ?>

                                <button
                                    type="submit"
                                    class="cart-remove-button"
                                >
                                    Remove
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

            <aside class="cart-summary">

                <h2>Order Summary</h2>

                <div class="cart-summary-row">
                    <span>Items (<?= $totalItems ?>)</span>

                    <strong>
                        <?= number_format($subtotal, 0) ?> IQD
                    </strong>
                </div>

                <div class="cart-summary-total">
                    <strong>Total</strong>

                    <strong>
                        <?= number_format($subtotal, 0) ?> IQD
                    </strong>
                </div>

                <p style="font-size:12px;color:#777;margin:15px 0;">
                    Delivery charges, if applicable, will be confirmed
                    with your order.
                </p>

                <?php if ($hasUnavailableItems): ?>

                    <span class="cart-checkout-disabled">
                        Update Your Cart First
                    </span>

                <?php else: ?>

                    <a
                        href="checkout.php"
                        class="btn"
                        style="display:block;text-align:center;margin-top:20px;"
                    >
                        Continue to Checkout
                    </a>

                <?php endif; ?>

                <a
                    href="shop.php"
                    style="display:block;text-align:center;margin-top:15px;color:#77685b;"
                >
                    Continue Shopping
                </a>

            </aside>

        </div>

    <?php endif; ?>

</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
