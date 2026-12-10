<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('shop.php');
}

$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
$variantId = filter_input(INPUT_POST, 'variant_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

if (!$quantity) {
    $quantity = filter_input(INPUT_POST, 'qty', FILTER_VALIDATE_INT);
}

$productId = (int)$productId;
$variantId = (int)$variantId;
$quantity = max(1, min(10, (int)($quantity ?: 1)));

if ($productId < 1 || $variantId < 1) {
    flash_set('Please select a product and an available size or colour.', 'error');
    redirect_to('shop.php');
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT
            pv.variant_id,
            pv.product_id,
            pv.stock_quantity,
            p.product_name
        FROM productvariants pv
        INNER JOIN products p
            ON p.product_id = pv.product_id
        WHERE pv.variant_id = ?
          AND pv.product_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new RuntimeException('Could not verify product availability.');
    }

    $stmt->bind_param('ii', $variantId, $productId);
    $stmt->execute();

    $variant = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$variant || (int)$variant['stock_quantity'] < 1) {
        throw new RuntimeException('This product option is currently out of stock.');
    }

    $stock = (int)$variant['stock_quantity'];

    if (empty($_SESSION['user_id'])) {
        if (!isset($_SESSION['guest_cart']) || !is_array($_SESSION['guest_cart'])) {
            $_SESSION['guest_cart'] = [];
        }

        $currentQuantity = (int)($_SESSION['guest_cart'][$variantId] ?? 0);
        $newQuantity = min($currentQuantity + $quantity, $stock);

        $_SESSION['guest_cart'][$variantId] = $newQuantity;

        $conn->commit();

        if ($newQuantity < $currentQuantity + $quantity) {
            flash_set('Quantity adjusted to the available stock.', 'warning');
        } else {
            flash_set('Product added to your cart.');
        }

        redirect_to('cart.php');
    }

    $userId = (int)$_SESSION['user_id'];

    if ($userId < 1) {
        throw new RuntimeException('Please sign in again.');
    }

    $stmt = $conn->prepare("
        SELECT cart_id
        FROM carts
        WHERE user_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new RuntimeException('Could not access your cart.');
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();

    $cart = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($cart) {
        $cartId = (int)$cart['cart_id'];
    } else {
        $stmt = $conn->prepare("
            INSERT INTO carts (user_id)
            VALUES (?)
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not create your cart.');
        }

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        $cartId = (int)$conn->insert_id;
        $stmt->close();
    }

    $stmt = $conn->prepare("
        SELECT cart_item_id, quantity
        FROM cartitems
        WHERE cart_id = ?
          AND variant_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$stmt) {
        throw new RuntimeException('Could not check your cart.');
    }

    $stmt->bind_param('ii', $cartId, $variantId);
    $stmt->execute();

    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $newQuantity = min(
            (int)$existing['quantity'] + $quantity,
            $stock
        );

        $cartItemId = (int)$existing['cart_item_id'];

        $stmt = $conn->prepare("
            UPDATE cartitems
            SET quantity = ?
            WHERE cart_item_id = ?
              AND cart_id = ?
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not update your cart.');
        }

        $stmt->bind_param('iii', $newQuantity, $cartItemId, $cartId);
    } else {
        $newQuantity = min($quantity, $stock);

        $stmt = $conn->prepare("
            INSERT INTO cartitems (cart_id, variant_id, quantity)
            VALUES (?, ?, ?)
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not add this product to your cart.');
        }

        $stmt->bind_param('iii', $cartId, $variantId, $newQuantity);
    }

    if (!$stmt->execute()) {
        throw new RuntimeException('Could not save your cart item.');
    }

    $stmt->close();
    $conn->commit();

    if ($newQuantity < $quantity) {
        flash_set('Quantity adjusted to the available stock.', 'warning');
    } else {
        flash_set('Product added to your cart.');
    }

    redirect_to('cart.php');

} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }

    error_log('STYLEMATE add-to-cart error: ' . $e->getMessage());

    flash_set(
        $e instanceof RuntimeException
            ? $e->getMessage()
            : 'We could not add this product. Please try again.',
        'error'
    );

    redirect_to(
        $productId > 0
            ? 'product.php?id=' . $productId
            : 'shop.php'
    );
}