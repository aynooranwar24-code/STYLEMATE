<?php
declare(strict_types=1);



if (session_status() === PHP_SESSION_NONE) {
    $secureCookie = (
        !empty($_SERVER['HTTPS']) &&
        $_SERVER['HTTPS'] !== 'off'
    );

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

/*
|--------------------------------------------------------------------------
| Output escaping
|--------------------------------------------------------------------------
*/

if (!function_exists('e')) {
    function e($value): string
    {
        return htmlspecialchars(
            (string)($value ?? ''),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }
}

/*
|--------------------------------------------------------------------------
| Currency
|--------------------------------------------------------------------------
*/

if (!function_exists('money_iqd')) {
    function money_iqd($value): string
    {
        return number_format((float)$value, 0) . ' $';
    }
}

/*
|--------------------------------------------------------------------------
| Redirect
|--------------------------------------------------------------------------
*/

if (!function_exists('redirect_to')) {
    function redirect_to(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| Flash messages
|--------------------------------------------------------------------------
*/

if (!function_exists('flash_set')) {
    function flash_set(
        string $message,
        string $type = 'success'
    ): void {
        $_SESSION['flash_message'] = $message;
        $_SESSION['flash_type'] = $type;
    }
}

if (!function_exists('flash_get')) {
    function flash_get(): ?array
    {
        if (!isset($_SESSION['flash_message'])) {
            return null;
        }

        $data = [
            'message' => (string)$_SESSION['flash_message'],
            'type' => (string)($_SESSION['flash_type'] ?? 'success')
        ];

        unset(
            $_SESSION['flash_message'],
            $_SESSION['flash_type']
        );

        return $data;
    }
}

/*
|--------------------------------------------------------------------------
| CSRF protection
|--------------------------------------------------------------------------
*/

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (
            empty($_SESSION['csrf_token']) ||
            !is_string($_SESSION['csrf_token'])
        ) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('csrf_is_valid')) {
    function csrf_is_valid(?string $token): bool
    {
        if (
            !is_string($token) ||
            $token === '' ||
            empty($_SESSION['csrf_token'])
        ) {
            return false;
        }

        return hash_equals(
            (string)$_SESSION['csrf_token'],
            $token
        );
    }
}

/*
|--------------------------------------------------------------------------
| Admin authorization
|--------------------------------------------------------------------------
*/

if (!function_exists('current_user_is_admin')) {
    function current_user_is_admin(): bool
    {
        return !empty($_SESSION['user_id']) &&
            (($_SESSION['role'] ?? '') === 'admin');
    }
}

if (!function_exists('require_admin')) {
    function require_admin(): void
    {
        if (!current_user_is_admin()) {
            http_response_code(403);
            exit('Access denied. Administrator access is required.');
        }
    }
}

/*
|--------------------------------------------------------------------------
| Product image
|--------------------------------------------------------------------------
*/

if (!function_exists('product_image')) {
    function product_image(
        mysqli $conn,
        int $productId
    ): string {
        $fallback = 'assets/images/shirt.jpg.jpg';

        if ($productId < 1) {
            return $fallback;
        }

        $stmt = $conn->prepare("
            SELECT image_url
            FROM productimages
            WHERE product_id = ?
            ORDER BY image_id ASC
            LIMIT 1
        ");

        if (!$stmt) {
            return $fallback;
        }

        $stmt->bind_param('i', $productId);

        if (!$stmt->execute()) {
            $stmt->close();
            return $fallback;
        }

        $result = $stmt->get_result();
        $row = $result ? $result->fetch_assoc() : null;
        $stmt->close();

        $path = trim((string)($row['image_url'] ?? ''));

        if ($path === '') {
            return $fallback;
        }

        $path = str_replace('\\', '/', $path);

        if (
            preg_match('~^(https?:)?//~i', $path) ||
            str_contains($path, '..') ||
            str_contains($path, "\0")
        ) {
            return $fallback;
        }

        return $path;
    }
}

if (!function_exists('get_product_image')) {
    function get_product_image(
        mysqli $conn,
        int $productId,
        string $basePath = ''
    ): string {
        return $basePath . product_image($conn, $productId);
    }
}

/*
|--------------------------------------------------------------------------
| User cart
|--------------------------------------------------------------------------
*/

if (!function_exists('get_or_create_cart')) {
    function get_or_create_cart(
        mysqli $conn,
        int $userId
    ): int {
        if ($userId < 1) {
            throw new InvalidArgumentException('Invalid user ID.');
        }

        $stmt = $conn->prepare("
            SELECT cart_id
            FROM carts
            WHERE user_id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not prepare cart query.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            return (int)$row['cart_id'];
        }

        $stmt = $conn->prepare("
            INSERT INTO carts (user_id)
            VALUES (?)
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not prepare cart insert.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }

        $cartId = (int)$conn->insert_id;
        $stmt->close();

        return $cartId;
    }
}

/*
|--------------------------------------------------------------------------
| User wishlist
|--------------------------------------------------------------------------
*/

if (!function_exists('get_or_create_wishlist')) {
    function get_or_create_wishlist(
        mysqli $conn,
        int $userId
    ): int {
        if ($userId < 1) {
            throw new InvalidArgumentException('Invalid user ID.');
        }

        $stmt = $conn->prepare("
            SELECT wishlist_id
            FROM wishlists
            WHERE user_id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not prepare wishlist query.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            return (int)$row['wishlist_id'];
        }

        $stmt = $conn->prepare("
            INSERT INTO wishlists (user_id)
            VALUES (?)
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not prepare wishlist insert.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }

        $wishlistId = (int)$conn->insert_id;
        $stmt->close();

        return $wishlistId;
    }
}

/*
|--------------------------------------------------------------------------
| Cart count
|--------------------------------------------------------------------------
*/

if (!function_exists('cart_count')) {
    function cart_count(mysqli $conn): int
    {
        if (empty($_SESSION['user_id'])) {
            $guestCart = $_SESSION['guest_cart'] ?? [];

            if (!is_array($guestCart)) {
                return 0;
            }

            $total = 0;

            foreach ($guestCart as $quantity) {
                $total += max(0, (int)$quantity);
            }

            return $total;
        }

        $userId = (int)$_SESSION['user_id'];

        if ($userId < 1) {
            return 0;
        }

        $stmt = $conn->prepare("
            SELECT COALESCE(SUM(ci.quantity), 0) AS total
            FROM cartitems AS ci
            INNER JOIN carts AS c
                ON c.cart_id = ci.cart_id
            WHERE c.user_id = ?
        ");

        if (!$stmt) {
            error_log('Cart count prepare error: ' . $conn->error);
            return 0;
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            error_log('Cart count execute error: ' . $stmt->error);
            $stmt->close();
            return 0;
        }

        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return (int)($row['total'] ?? 0);
    }
}

/*
|--------------------------------------------------------------------------
| Wishlist count
|--------------------------------------------------------------------------
*/

if (!function_exists('wishlist_count')) {
    function wishlist_count(mysqli $conn): int
    {
        if (!empty($_SESSION['user_id'])) {
            $userId = (int)$_SESSION['user_id'];

            if ($userId < 1) {
                return 0;
            }

            $stmt = $conn->prepare("
                SELECT COUNT(*) AS total
                FROM wishlistitems AS wi
                INNER JOIN wishlists AS w
                    ON w.wishlist_id = wi.wishlist_id
                WHERE w.user_id = ?
            ");

            if (!$stmt) {
                return 0;
            }

            $stmt->bind_param('i', $userId);

            if (!$stmt->execute()) {
                $stmt->close();
                return 0;
            }

            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            return (int)($row['total'] ?? 0);
        }

        $guestWishlist = $_SESSION['guest_wishlist'] ?? [];

        return is_array($guestWishlist)
            ? count($guestWishlist)
            : 0;
    }
}

/*
|--------------------------------------------------------------------------
| Page header
|--------------------------------------------------------------------------
*/

if (!function_exists('page_header')) {
    function page_header(
        string $title,
        string $basePath = '../',
        string $bodyClass = ''
    ): void {
        global $conn;

        $GLOBALS['page_title'] = $title;
        $GLOBALS['basePath'] = $basePath;
        $GLOBALS['bodyClass'] = $bodyClass;

        require __DIR__ . '/header.php';
    }
}

/*
|--------------------------------------------------------------------------
| Page footer
|--------------------------------------------------------------------------
*/

if (!function_exists('page_footer')) {
    function page_footer(string $basePath = '../'): void
    {
        $GLOBALS['basePath'] = $basePath;

        require __DIR__ . '/footer.php';
    }
}
