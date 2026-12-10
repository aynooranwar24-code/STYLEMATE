<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('checkout.php');
}

/*
|--------------------------------------------------------------------------
| CSRF validation
|--------------------------------------------------------------------------
*/

$token = $_POST['csrf_token'] ?? '';

if (
    !is_string($token) ||
    empty($_SESSION['cart_csrf']) ||
    !hash_equals((string)$_SESSION['cart_csrf'], $token)
) {
    flash_set('Your session expired. Please refresh checkout and try again.', 'error');
    redirect_to('checkout.php');
}

/*
|--------------------------------------------------------------------------
| Delivery information
|--------------------------------------------------------------------------
*/

$fullName = trim((string)($_POST['full_name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? ''));
$city = trim((string)($_POST['city'] ?? ''));
$address = trim((string)($_POST['address'] ?? ''));
$paymentMethod = (string)($_POST['payment_method'] ?? '');

if (
    $fullName === '' ||
    $phone === '' ||
    $city === '' ||
    $address === ''
) {
    flash_set('Please complete all required delivery information.', 'error');
    redirect_to('checkout.php');
}

if (
    strlen($fullName) > 150 ||
    strlen($email) > 190 ||
    strlen($phone) > 30 ||
    strlen($city) > 100 ||
    strlen($address) > 2000
) {
    flash_set('Some delivery information is too long.', 'error');
    redirect_to('checkout.php');
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    flash_set('Please enter a valid email address.', 'error');
    redirect_to('checkout.php');
}

if ($paymentMethod !== 'cod') {
    flash_set('Only Cash on Delivery is currently available.', 'error');
    redirect_to('checkout.php');
}

$userId = !empty($_SESSION['user_id'])
    ? (int)$_SESSION['user_id']
    : null;

if ($userId !== null && $userId < 1) {
    $userId = null;
}

$isGuest = $userId === null;

$customerEmail = $email !== '' ? $email : null;
$paymentLabel = 'Cash on Delivery';

$shippingAddress =
    "Name: " . $fullName . "\n" .
    "Email: " . ($email !== '' ? $email : 'Not provided') . "\n" .
    "Phone: " . $phone . "\n" .
    "City: " . $city . "\n" .
    "Address: " . $address;

/*
|--------------------------------------------------------------------------
| Place order
|--------------------------------------------------------------------------
*/

$orderId = 0;
$totalAmount = 0.0;
$cartId = 0;
$guestCartToClear = false;

try {
    $conn->begin_transaction();

    /*
    |--------------------------------------------------------------------------
    | Load cart items
    |--------------------------------------------------------------------------
    */

    $cartItems = [];

    if (!$isGuest) {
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

        if (!$cart) {
            throw new RuntimeException('Your cart is empty.');
        }

        $cartId = (int)$cart['cart_id'];

        $stmt = $conn->prepare("
            SELECT variant_id, quantity
            FROM cartitems
            WHERE cart_id = ?
            FOR UPDATE
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not load your cart items.');
        }

        $stmt->bind_param('i', $cartId);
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

        $guestCartToClear = true;
    }

    if (!$cartItems) {
        throw new RuntimeException('Your cart is empty.');
    }

    /*
    |--------------------------------------------------------------------------
    | Lock variants, verify stock and calculate total
    |--------------------------------------------------------------------------
    */

    $orderLines = [];

    $variantStmt = $conn->prepare("
        SELECT
            pv.variant_id,
            pv.stock_quantity,
            p.product_id,
            p.product_name,
            p.price
        FROM productvariants pv
        INNER JOIN products p
            ON p.product_id = pv.product_id
        WHERE pv.variant_id = ?
        LIMIT 1
        FOR UPDATE
    ");

    if (!$variantStmt) {
        throw new RuntimeException('Could not verify product availability.');
    }

    foreach ($cartItems as $cartItem) {
        $variantId = (int)$cartItem['variant_id'];
        $quantity = (int)$cartItem['quantity'];

        if ($variantId < 1 || $quantity < 1 || $quantity > 100) {
            throw new RuntimeException('Invalid product quantity.');
        }

        $variantStmt->bind_param('i', $variantId);
        $variantStmt->execute();

        $product = $variantStmt->get_result()->fetch_assoc();

        if (!$product) {
            throw new RuntimeException(
                'A product in your cart is no longer available.'
            );
        }

        $stock = (int)$product['stock_quantity'];

        if ($stock < $quantity) {
            throw new RuntimeException(
                'Not enough stock for ' .
                $product['product_name'] .
                '. Available quantity: ' . $stock
            );
        }

        $price = (float)$product['price'];

        if ($price < 0) {
            throw new RuntimeException('Invalid product price.');
        }

        $totalAmount += $price * $quantity;

        $orderLines[] = [
            'variant_id' => $variantId,
            'quantity' => $quantity,
            'price' => $price
        ];
    }

    $variantStmt->close();

    /*
    |--------------------------------------------------------------------------
    | Create order record
    |--------------------------------------------------------------------------
    */

    $stmt = $conn->prepare("
        INSERT INTO orders (
            user_id,
            total_amount,
            shipping_address,
            order_status,
            customer_name,
            customer_email,
            customer_phone,
            payment_method
        )
        VALUES (?, ?, ?, 'Pending', ?, ?, ?, ?)
    ");

    if (!$stmt) {
        throw new RuntimeException('Could not prepare your order.');
    }

    $stmt->bind_param(
        'idsssss',
        $userId,
        $totalAmount,
        $shippingAddress,
        $fullName,
        $customerEmail,
        $phone,
        $paymentLabel
    );

    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Could not save your order: ' . $error);
    }

    $orderId = (int)$conn->insert_id;
    $stmt->close();

    if ($orderId < 1) {
        throw new RuntimeException('Could not create your order number.');
    }

    /*
    |--------------------------------------------------------------------------
    | Save order items and decrease stock
    |--------------------------------------------------------------------------
    */

    $itemStmt = $conn->prepare("
        INSERT INTO orderitems (
            order_id,
            variant_id,
            quantity,
            price
        )
        VALUES (?, ?, ?, ?)
    ");

    $stockStmt = $conn->prepare("
        UPDATE productvariants
        SET stock_quantity = stock_quantity - ?
        WHERE variant_id = ?
          AND stock_quantity >= ?
    ");

    if (!$itemStmt || !$stockStmt) {
        throw new RuntimeException('Could not prepare order products.');
    }

    foreach ($orderLines as $line) {
        $variantId = (int)$line['variant_id'];
        $quantity = (int)$line['quantity'];
        $price = (float)$line['price'];

        $itemStmt->bind_param(
            'iiid',
            $orderId,
            $variantId,
            $quantity,
            $price
        );

        if (!$itemStmt->execute()) {
            throw new RuntimeException('Could not save an order product.');
        }

        $stockStmt->bind_param(
            'iii',
            $quantity,
            $variantId,
            $quantity
        );

        if (
            !$stockStmt->execute() ||
            $stockStmt->affected_rows !== 1
        ) {
            throw new RuntimeException(
                'Product stock changed. Please review your cart and try again.'
            );
        }
    }

    $itemStmt->close();
    $stockStmt->close();

    /*
    |--------------------------------------------------------------------------
    | Clear logged-in cart inside the transaction
    |--------------------------------------------------------------------------
    */

    if (!$isGuest) {
        $stmt = $conn->prepare("
            DELETE FROM cartitems
            WHERE cart_id = ?
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not clear your cart.');
        }

        $stmt->bind_param('i', $cartId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Could not clear your cart.');
        }

        $stmt->close();
    }

    /*
    |--------------------------------------------------------------------------
    | Commit order
    |--------------------------------------------------------------------------
    */

    $conn->commit();

    // Clear the guest cart only after the database transaction succeeds.
    if ($guestCartToClear) {
        unset($_SESSION['guest_cart']);
    }

    $_SESSION['last_order_id'] = $orderId;
    $_SESSION['last_order_guest'] = $isGuest;

    unset($_SESSION['cart_csrf']);

    redirect_to('order_success.php');

} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $rollbackError) {
        error_log('STYLEMATE order rollback error: ' . $rollbackError->getMessage());
    }

    error_log('STYLEMATE place-order error: ' . $e->getMessage());

    $message = $e->getMessage();

    if (
        $e instanceof RuntimeException &&
        (
            $message === 'Your cart is empty.' ||
            str_contains($message, 'Not enough stock') ||
            str_contains($message, 'no longer available') ||
            str_contains($message, 'Invalid product') ||
            str_contains($message, 'Product stock changed')
        )
    ) {
        flash_set($message, 'error');
    } else {
        flash_set(
            'We could not place your order. Please try again.',
            'error'
        );
    }

    redirect_to('checkout.php');
}