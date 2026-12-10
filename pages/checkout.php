<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$basePath = '../';
$userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;

if (empty($_SESSION['cart_csrf'])) {
    $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['cart_csrf'];

$user = [
    'first_name' => '',
    'last_name' => '',
    'email' => '',
    'phone' => '',
    'address' => ''
];

$items = [];
$subtotal = 0.0;
$totalItems = 0;
$errorMessage = '';

try {
    if ($userId > 0) {
        $stmt = $conn->prepare("
            SELECT first_name, last_name, email, phone, address
            FROM users
            WHERE user_id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not load your account details.');
        }

        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc() ?: $user;
        $stmt->close();
    }

    $cartItems = [];

    if ($userId > 0) {
        $stmt = $conn->prepare("
            SELECT ci.variant_id, ci.quantity
            FROM carts ca
            INNER JOIN cartitems ci ON ci.cart_id = ca.cart_id
            WHERE ca.user_id = ?
            ORDER BY ci.cart_item_id DESC
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not load your cart.');
        }

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $cartItems[] = [
                'variant_id' => (int)$row['variant_id'],
                'quantity' => (int)$row['quantity']
            ];
        }

        $stmt->close();
    } else {
        $guestCart = $_SESSION['guest_cart'] ?? [];

        if (!is_array($guestCart)) {
            $guestCart = [];
        }

        foreach ($guestCart as $variantId => $quantity) {
            $variantId = (int)$variantId;
            $quantity = (int)$quantity;

            if ($variantId > 0 && $quantity > 0) {
                $cartItems[] = [
                    'variant_id' => $variantId,
                    'quantity' => $quantity
                ];
            }
        }
    }

    $productStmt = $conn->prepare("
        SELECT
            pv.variant_id,
            pv.stock_quantity,
            p.product_id,
            p.product_name,
            p.price,
            s.size_name,
            cl.color_name,
            (
                SELECT pi.image_url
                FROM productimages pi
                WHERE pi.product_id = p.product_id
                ORDER BY pi.image_id ASC
                LIMIT 1
            ) AS image_url
        FROM productvariants pv
        INNER JOIN products p ON p.product_id = pv.product_id
        LEFT JOIN sizes s ON s.size_id = pv.size_id
        LEFT JOIN colors cl ON cl.color_id = pv.color_id
        WHERE pv.variant_id = ?
        LIMIT 1
    ");

    if (!$productStmt) {
        throw new RuntimeException('Could not load your cart products.');
    }

    foreach ($cartItems as $cartItem) {
        $variantId = (int)$cartItem['variant_id'];
        $quantity = (int)$cartItem['quantity'];

        $productStmt->bind_param('i', $variantId);
        $productStmt->execute();

        $product = $productStmt->get_result()->fetch_assoc();

        if (!$product || (int)$product['stock_quantity'] < 1) {
            if ($userId === 0) {
                unset($_SESSION['guest_cart'][$variantId]);
            }
            continue;
        }

        $stock = (int)$product['stock_quantity'];
        $quantity = min($quantity, $stock);

        if ($quantity < 1) {
            continue;
        }

        if ($userId === 0) {
            $_SESSION['guest_cart'][$variantId] = $quantity;
        }

        $product['quantity'] = $quantity;
        $product['line_total'] = (float)$product['price'] * $quantity;

        $items[] = $product;
        $subtotal += $product['line_total'];
        $totalItems += $quantity;
    }

    $productStmt->close();

} catch (Throwable $e) {
    error_log('STYLEMATE checkout error: ' . $e->getMessage());
    $errorMessage = 'We could not load your checkout. Please try again.';
}

if (!$items && !$errorMessage) {
    flash_set('Your cart is empty. Add products before checkout.', 'error');
    redirect_to('cart.php');
}

$fullName = trim(
    ($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')
);

page_header('Checkout', $basePath, 'checkout-page');
?>

<style>
.checkout-page {
    max-width: 1180px;
    margin: 55px auto 85px;
    padding: 0 22px;
    color: #29251f;
}

.checkout-heading {
    margin-bottom: 35px;
}

.checkout-heading h1 {
    font-family: Georgia, serif;
    font-size: 38px;
    font-weight: 500;
    margin: 0 0 10px;
}

.checkout-heading p,
.checkout-note {
    color: #777;
    font-size: 14px;
    line-height: 1.7;
}

.checkout-layout {
    display: grid;
    grid-template-columns: 1.35fr .85fr;
    gap: 35px;
    align-items: start;
}

.checkout-panel {
    background: #fff;
    border: 1px solid #e9e4dc;
    padding: 30px;
    margin-bottom: 22px;
}

.checkout-panel h2 {
    font-family: Georgia, serif;
    font-size: 23px;
    font-weight: 500;
    margin: 0 0 25px;
}

.checkout-form .form-group {
    margin-bottom: 19px;
}

.checkout-form label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 8px;
}

.checkout-form input,
.checkout-form textarea {
    width: 100%;
    padding: 13px 14px;
    border: 1px solid #ded8cf;
    background: #fff;
    font-family: inherit;
    font-size: 14px;
    outline: none;
    border-radius: 0;
    box-sizing: border-box;
}

.checkout-form input:focus,
.checkout-form textarea:focus {
    border-color: #8b735b;
}

.checkout-form textarea {
    min-height: 110px;
    resize: vertical;
}

.checkout-payment {
    border: 1px solid #ded8cf;
    padding: 17px;
    display: flex;
    gap: 12px;
    align-items: flex-start;
}

.checkout-payment input {
    width: auto;
    margin-top: 4px;
}

.checkout-payment strong {
    display: block;
    font-size: 14px;
    margin-bottom: 5px;
}

.checkout-payment small {
    color: #777;
    line-height: 1.5;
}

.checkout-product {
    display: flex;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #eeeae4;
}

.checkout-product img {
    width: 78px;
    height: 95px;
    object-fit: cover;
    background: #f4f1ec;
}

.checkout-product-info {
    flex: 1;
    min-width: 0;
}

.checkout-product-info h3 {
    font-size: 14px;
    font-weight: 600;
    margin: 2px 0 8px;
}

.checkout-product-info p {
    font-size: 12px;
    color: #777;
    margin: 5px 0;
}

.checkout-product-price {
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}

.checkout-total-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 0;
    font-size: 14px;
}

.checkout-grand-total {
    border-top: 1px solid #ded8cf;
    margin-top: 10px;
    padding-top: 20px;
    font-size: 18px;
    font-weight: 700;
}

.place-order-btn {
    width: 100%;
    padding: 17px;
    margin-top: 20px;
    border: 0;
    background: #29251f;
    color: white;
    font-size: 13px;
    letter-spacing: 1.5px;
    cursor: pointer;
    transition: .2s;
}

.place-order-btn:hover {
    background: #806b55;
}

.checkout-error {
    padding: 15px;
    margin-bottom: 20px;
    background: #fff0ef;
    color: #a12b25;
    border: 1px solid #edc8c4;
}

.checkout-back {
    display: inline-block;
    margin-top: 15px;
    color: #806b55;
}

@media(max-width: 800px) {
    .checkout-layout {
        grid-template-columns: 1fr;
    }

    .checkout-heading h1 {
        font-size: 31px;
    }
}

@media(max-width: 500px) {
    .checkout-panel {
        padding: 20px;
    }
}
</style>

<section class="checkout-page">

    <div class="checkout-heading">
        <span class="eyebrow">ALMOST YOURS</span>
        <h1>Checkout</h1>
        <p>Complete your delivery details and place your order.</p>
    </div>

    <?php if ($errorMessage): ?>
        <div class="checkout-error">
            <?= e($errorMessage) ?>
        </div>
        <a class="checkout-back" href="cart.php">Return to your cart</a>
    <?php else: ?>

        <div class="checkout-layout">

            <div>
                <form
                    action="place_order.php"
                    method="POST"
                    class="checkout-form"
                    id="checkoutForm"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrfToken) ?>"
                    >

                    <input type="hidden" name="payment_method" value="cod">

                    <section class="checkout-panel">
                        <h2>Delivery Information</h2>

                        <div class="form-group">
                            <label for="full_name">Full Name *</label>
                            <input
                                type="text"
                                id="full_name"
                                name="full_name"
                                value="<?= e($fullName) ?>"
                                maxlength="150"
                                autocomplete="name"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="email">Email Address</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                value="<?= e($user['email'] ?? '') ?>"
                                maxlength="190"
                                autocomplete="email"
                            >
                        </div>

                        <div class="form-group">
                            <label for="phone">Phone Number *</label>
                            <input
                                type="tel"
                                id="phone"
                                name="phone"
                                value="<?= e($user['phone'] ?? '') ?>"
                                maxlength="30"
                                autocomplete="tel"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="city">City *</label>
                            <input
                                type="text"
                                id="city"
                                name="city"
                                maxlength="100"
                                autocomplete="address-level2"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="address">Full Delivery Address *</label>
                            <textarea
                                id="address"
                                name="address"
                                maxlength="2000"
                                autocomplete="street-address"
                                placeholder="Enter your complete delivery address..."
                                required
                            ><?= e($user['address'] ?? '') ?></textarea>
                        </div>
                    </section>

                    <section class="checkout-panel">
                        <h2>Payment Method</h2>

                        <label class="checkout-payment">
                            <input
                                type="radio"
                                name="payment_display"
                                value="cod"
                                checked
                                disabled
                            >
                            <span>
                                <strong>Cash on Delivery</strong>
                                <small>Pay when your order is delivered.</small>
                            </span>
                        </label>
                    </section>

                    <button class="place-order-btn" type="submit">
                        PLACE ORDER
                    </button>

                    <p class="checkout-note">
                        Your order will be confirmed by the STYLEMATE team.
                        No online payment is required.
                    </p>
                </form>
            </div>

            <aside class="checkout-panel">
                <h2>Order Summary</h2>

                <?php foreach ($items as $item): ?>
                    <?php
                    $image = product_image(
                        $conn,
                        (int)$item['product_id']
                    );

                    $optionParts = [];

                    if (!empty($item['size_name'])) {
                        $optionParts[] = $item['size_name'];
                    }

                    if (!empty($item['color_name'])) {
                        $optionParts[] = $item['color_name'];
                    }
                    ?>

                    <div class="checkout-product">
                        <img
                            src="../<?= e($image) ?>"
                            alt="<?= e($item['product_name']) ?>"
                        >

                        <div class="checkout-product-info">
                            <h3><?= e($item['product_name']) ?></h3>

                            <?php if ($optionParts): ?>
                                <p><?= e(implode(' / ', $optionParts)) ?></p>
                            <?php endif; ?>

                            <p>Quantity: <?= (int)$item['quantity'] ?></p>
                        </div>

                        <div class="checkout-product-price">
                            <?= money_iqd($item['line_total']) ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="checkout-total-row">
                    <span>Items</span>
                    <strong><?= (int)$totalItems ?></strong>
                </div>

                <div class="checkout-total-row">
                    <span>Subtotal</span>
                    <strong><?= money_iqd($subtotal) ?></strong>
                </div>

                <div class="checkout-total-row">
                    <span>Delivery</span>
                    <strong>To be confirmed</strong>
                </div>

                <div class="checkout-total-row checkout-grand-total">
                    <span>Order Total</span>
                    <strong><?= money_iqd($subtotal) ?></strong>
                </div>

                <p class="checkout-note">
                    Delivery charges, if any, will be confirmed before delivery.
                    They are not included in this order total.
                </p>
            </aside>

        </div>
    <?php endif; ?>

</section>

<?php page_footer($basePath); ?>