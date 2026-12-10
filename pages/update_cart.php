
<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function updateCartRedirect(): void {
    header('Location: cart.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    updateCartRedirect();
}

// CSRF validation
$token = $_POST['csrf_token'] ?? '';

if (
    empty($_SESSION['cart_csrf']) ||
    !is_string($token) ||
    !hash_equals((string)$_SESSION['cart_csrf'], $token)
) {
    flash_set('Your session expired. Please try again.', 'error');
    updateCartRedirect();
}

// Validate input
$variantId = filter_input(INPUT_POST, 'variant_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

if (!$variantId || $variantId < 1 || !$quantity || $quantity < 1) {
    flash_set('Invalid product quantity.', 'error');
    updateCartRedirect();
}

try {

    // Check available stock
    $stmt = $conn->prepare("
        SELECT stock_quantity
        FROM productvariants
        WHERE variant_id = ?
        LIMIT 1
    ");

    if (!$stmt) {
        throw new Exception('Could not prepare stock query.');
    }

    $stmt->bind_param("i", $variantId);

    if (!$stmt->execute()) {
        throw new Exception('Could not check product stock.');
    }

    $variant = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$variant) {
        throw new Exception('Product variant not found.');
    }

    $stock = (int)$variant['stock_quantity'];

    if ($stock < 1) {
        throw new Exception('This product is currently out of stock.');
    }

    if ($quantity > $stock) {
        $quantity = $stock;
        flash_set('Quantity was adjusted to the available stock.', 'error');
    }

    // GUEST CART
    if (empty($_SESSION['user_id'])) {

        if (
            !isset($_SESSION['guest_cart']) ||
            !is_array($_SESSION['guest_cart']) ||
            !array_key_exists($variantId, $_SESSION['guest_cart'])
        ) {
            throw new Exception('Product was not found in your cart.');
        }

        $_SESSION['guest_cart'][$variantId] = $quantity;

        flash_set('Your cart has been updated.');

    }

    // LOGGED-IN USER CART
    else {

        $userId = (int)$_SESSION['user_id'];

        $cartItemId = filter_input(
            INPUT_POST,
            'cart_item_id',
            FILTER_VALIDATE_INT
        );

        if (!$cartItemId || $cartItemId < 1) {
            throw new Exception('Invalid cart item.');
        }

        $stmt = $conn->prepare("
            UPDATE cartitems AS ci
            INNER JOIN carts AS c
                ON c.cart_id = ci.cart_id
            SET ci.quantity = ?
            WHERE ci.cart_item_id = ?
              AND ci.variant_id = ?
              AND c.user_id = ?
        ");

        if (!$stmt) {
            throw new Exception('Could not prepare cart update.');
        }

        $stmt->bind_param(
            "iiii",
            $quantity,
            $cartItemId,
            $variantId,
            $userId
        );

        if (!$stmt->execute()) {
            throw new Exception('Could not update cart.');
        }

        if ($stmt->affected_rows === 0) {

            // Check whether the item exists with the requested quantity.
            $stmt->close();

            $check = $conn->prepare("
                SELECT ci.cart_item_id
                FROM cartitems AS ci
                INNER JOIN carts AS c
                    ON c.cart_id = ci.cart_id
                WHERE ci.cart_item_id = ?
                  AND ci.variant_id = ?
                  AND c.user_id = ?
                LIMIT 1
            ");

            if (!$check) {
                throw new Exception('Could not verify cart item.');
            }

            $check->bind_param(
                "iii",
                $cartItemId,
                $variantId,
                $userId
            );

            $check->execute();
            $exists = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$exists) {
                throw new Exception('Product was not found in your cart.');
            }

        } else {
            $stmt->close();
        }

        flash_set('Your cart has been updated.');
    }

} catch (Throwable $e) {

    error_log('Update cart error: ' . $e->getMessage());

    flash_set(
        $e->getMessage() ?: 'Could not update your cart.',
        'error'
    );
}

updateCartRedirect();
