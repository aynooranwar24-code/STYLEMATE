<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('cart.php');
}

$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['cart_csrf']) ||
    !hash_equals((string)$_SESSION['cart_csrf'], $token)
) {
    flash_set('Your session expired. Please refresh your cart and try again.', 'error');
    redirect_to('cart.php');
}

$variantId = filter_input(INPUT_POST, 'variant_id', FILTER_VALIDATE_INT);
$variantId = (int)$variantId;

if ($variantId < 1) {
    flash_set('Invalid cart item.', 'error');
    redirect_to('cart.php');
}

try {
    if (empty($_SESSION['user_id'])) {
        if (
            isset($_SESSION['guest_cart']) &&
            is_array($_SESSION['guest_cart']) &&
            array_key_exists($variantId, $_SESSION['guest_cart'])
        ) {
            unset($_SESSION['guest_cart'][$variantId]);

            if (empty($_SESSION['guest_cart'])) {
                unset($_SESSION['guest_cart']);
            }

            flash_set('Product removed from your cart.');
        } else {
            flash_set('Product was not found in your cart.', 'error');
        }

        redirect_to('cart.php');
    }

    $userId = (int)$_SESSION['user_id'];
    $cartItemId = filter_input(INPUT_POST, 'cart_item_id', FILTER_VALIDATE_INT);
    $cartItemId = (int)$cartItemId;

    if ($userId < 1 || $cartItemId < 1) {
        throw new RuntimeException('Invalid cart item.');
    }

    $stmt = $conn->prepare("
        DELETE ci
        FROM cartitems ci
        INNER JOIN carts c
            ON c.cart_id = ci.cart_id
        WHERE ci.cart_item_id = ?
          AND ci.variant_id = ?
          AND c.user_id = ?
    ");

    if (!$stmt) {
        throw new RuntimeException('Could not prepare the remove request.');
    }

    $stmt->bind_param('iii', $cartItemId, $variantId, $userId);

    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Could not remove this product.');
    }

    $removed = $stmt->affected_rows;
    $stmt->close();

    if ($removed > 0) {
        flash_set('Product removed from your cart.');
    } else {
        flash_set('Product was not found in your cart.', 'error');
    }

} catch (Throwable $e) {
    error_log('STYLEMATE remove-cart error: ' . $e->getMessage());

    flash_set(
        $e instanceof RuntimeException
            ? $e->getMessage()
            : 'We could not remove this product. Please try again.',
        'error'
    );
}

redirect_to('cart.php');