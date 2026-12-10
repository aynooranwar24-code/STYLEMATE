
<?php
$basePath = $basePath ?? '../';
$pageTitle = $page_title ?? 'STYLEMATE';
$bodyClass = $bodyClass ?? '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$loggedIn = !empty($_SESSION['user_id']);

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

$cartN = (
    isset($conn) &&
    $conn instanceof mysqli &&
    function_exists('cart_count')
) ? cart_count($conn) : 0;

$wishN = (
    isset($conn) &&
    $conn instanceof mysqli &&
    function_exists('wishlist_count')
) ? wishlist_count($conn) : 0;

$flash = function_exists('flash_get') ? flash_get() : null;
$current = basename($_SERVER['PHP_SELF'] ?? '');

$accountUrl = $loggedIn
    ? $basePath . 'pages/profile.php'
    : $basePath . 'auth/login.php';

$isAdmin = function_exists('current_user_is_admin')
    && current_user_is_admin();
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#faf9f6">

    <title><?= e($pageTitle) ?> | STYLEMATE</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap"
        rel="stylesheet"
    >

    <link rel="stylesheet"
          href="<?= e($basePath) ?>assets/css/style.css">

    <script defer src="<?= e($basePath) ?>assets/js/script.js"></script>

    <style>
        .site-header,
        .site-header * {
            box-sizing: border-box;
        }

        .site-header {
            width: 100%;
            background: #fff;
            color: #292720;
            border-bottom: 1px solid #eeeae3;
            position: relative;
            z-index: 100;
            font-family: 'DM Sans', sans-serif;
        }

        .header-main {
            max-width: 1440px;
            min-height: 100px;
            margin: 0 auto;
            padding: 18px 5.5%;
            display: grid;
            grid-template-columns: 1fr minmax(220px, 390px) 1fr;
            align-items: center;
            gap: 35px;
        }

        .brand {
            display: inline-flex;
            flex-direction: column;
            align-items: flex-start;
            width: fit-content;
            text-decoration: none;
            color: #292720;
            font-family: 'Playfair Display', Georgia, serif;
            font-size: 31px;
            font-weight: 700;
            letter-spacing: 3px;
            line-height: 1.1;
        }

        .brand span {
            margin-top: 7px;
            font-family: 'DM Sans', sans-serif;
            font-size: 9px;
            font-weight: 600;
            letter-spacing: 3px;
            color: #a18c70;
        }

        .header-search {
            width: 100%;
            height: 43px;
            display: flex;
            align-items: center;
            border: 1px solid #e9e5de;
            border-radius: 3px;
            background: #faf9f6;
            overflow: hidden;
        }

        .header-search input {
            flex: 1;
            min-width: 0;
            height: 100%;
            padding: 0 15px;
            border: 0;
            outline: none;
            background: transparent;
            color: #292720;
            font-family: inherit;
            font-size: 12px;
        }

        .header-search input::placeholder {
            color: #aaa49a;
        }

        .header-search button {
            width: 45px;
            height: 100%;
            border: 0;
            background: transparent;
            color: #51483d;
            cursor: pointer;
            display: grid;
            place-items: center;
        }

        .header-search button:hover {
            color: #a18c70;
        }

        .header-search svg {
            width: 19px;
            height: 19px;
            fill: none;
            stroke: currentColor;
            stroke-width: 1.6;
            stroke-linecap: round;
        }

        .header-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 25px;
        }

        .header-actions a {
            position: relative;
            display: flex;
            align-items: center;
            flex-direction: column;
            gap: 5px;
            text-decoration: none;
            color: #51483d;
            font-size: 19px;
            transition: color .2s ease;
        }

        .header-actions a:hover {
            color: #a18c70;
        }

        .header-actions small {
            font-family: 'DM Sans', sans-serif;
            font-size: 10px;
            font-weight: 500;
        }

        .header-actions b {
            position: absolute;
            top: -8px;
            right: -10px;
            min-width: 17px;
            height: 17px;
            padding: 0 4px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: #a18c70;
            color: #fff;
            font-size: 9px;
            font-weight: 600;
        }

        .main-nav {
            min-height: 49px;
            padding: 0 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 34px;
            border-top: 1px solid #f2efe9;
        }

        .main-nav a {
            position: relative;
            padding: 16px 0;
            color: #625d54;
            text-decoration: none;
            text-transform: uppercase;
            font-size: 10px;
            font-weight: 600;
            letter-spacing: 1.1px;
            transition: color .2s ease;
        }

        .main-nav a::after {
            content: '';
            position: absolute;
            left: 0;
            right: 0;
            bottom: 9px;
            height: 1px;
            background: #a18c70;
            transform: scaleX(0);
            transform-origin: center;
            transition: transform .2s ease;
        }

        .main-nav a:hover,
        .main-nav a.is-active {
            color: #a18c70;
        }

        .main-nav a:hover::after,
        .main-nav a.is-active::after {
            transform: scaleX(1);
        }

        .menu-toggle {
            display: none;
            border: 0;
            background: transparent;
            padding: 8px;
            cursor: pointer;
        }

        .menu-toggle span {
            display: block;
            width: 22px;
            height: 1.5px;
            margin: 5px 0;
            background: #51483d;
        }

        .flash {
            max-width: 1200px;
            margin: 18px auto;
            padding: 13px 18px;
            border-radius: 3px;
        }

        @media (max-width: 900px) {
            .header-main {
                padding: 17px 4%;
                gap: 20px;
                grid-template-columns: 1fr minmax(180px, 1fr) 1fr;
            }

            .brand {
                font-size: 25px;
            }

            .header-actions {
                gap: 16px;
            }

            .main-nav {
                gap: 22px;
            }
        }

        @media (max-width: 650px) {
            .header-main {
                min-height: 76px;
                padding: 13px 17px;
                grid-template-columns: 35px 1fr auto;
                gap: 10px;
            }

            .menu-toggle {
                display: block;
                grid-column: 1;
                grid-row: 1;
            }

            .brand {
                grid-column: 2;
                grid-row: 1;
                justify-self: center;
                align-items: center;
                font-size: 23px;
                letter-spacing: 2px;
            }

            .brand span {
                font-size: 7px;
                letter-spacing: 2px;
            }

            .header-search {
                grid-column: 1 / -1;
                grid-row: 2;
                height: 39px;
                margin-top: 8px;
            }

            .header-actions {
                grid-column: 3;
                grid-row: 1;
                gap: 12px;
            }

            .header-actions a {
                font-size: 17px;
            }

            .header-actions small {
                display: none;
            }

            .main-nav {
                display: none;
                padding: 12px 22px 20px;
                flex-direction: column;
                align-items: stretch;
                gap: 0;
                border-top: 1px solid #eeeae3;
            }

            .main-nav.is-open {
                display: flex;
            }

            .main-nav a {
                padding: 13px 3px;
                border-bottom: 1px solid #f1eee8;
                font-size: 11px;
            }

            .main-nav a::after {
                display: none;
            }
        }

        @media (min-width: 651px) {
            .main-nav {
                display: flex !important;
            }
        }
    </style>
</head>

<body class="<?= e($bodyClass) ?>">

    <header class="site-header">

        <div class="header-main">

            <button
                class="menu-toggle"
                type="button"
                aria-label="Open navigation"
                aria-expanded="false"
                data-menu-toggle
            >
                <span></span>
                <span></span>
            </button>

            <a class="brand"
               href="<?= e($basePath) ?>index.php"
               aria-label="STYLEMATE home">
                STYLEMATE
                <span>FASHION, YOUR WAY</span>
            </a>

            <form
                class="header-search"
                action="<?= e($basePath) ?>pages/shop.php"
                method="get"
            >
                <input
                    type="search"
                    name="search"
                    placeholder="Search pieces, styles..."
                    value="<?= e($_GET['search'] ?? '') ?>"
                    aria-label="Search products"
                >

                <button type="submit" aria-label="Search">
                    <svg viewBox="0 0 24 24">
                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                        <path d="m16 16 5 5"></path>
                    </svg>
                </button>
            </form>

            <div class="header-actions">

                <a href="<?= e($basePath) ?>pages/wishlist.php"
                   aria-label="Wishlist">
                    ♡
                    <small>Wishlist</small>
                    <?php if ($wishN > 0): ?>
                        <b><?= (int)$wishN ?></b>
                    <?php endif; ?>
                </a>

                <a href="<?= e($basePath) ?>pages/cart.php"
                   aria-label="Shopping cart">
                    🛍️
                    <small>Cart</small>
                    <?php if ($cartN > 0): ?>
                        <b><?= (int)$cartN ?></b>
                    <?php endif; ?>
                </a>

                <a href="<?= e($accountUrl) ?>" aria-label="Account">
                    ♙
                    <small>Account</small>
                </a>

            </div>
        </div>

        <nav class="main-nav" data-main-nav>

            <a class="<?= $current === 'index.php' ? 'is-active' : '' ?>"
               href="<?= e($basePath) ?>index.php">Home</a>

            <a class="<?= $current === 'shop.php' ? 'is-active' : '' ?>"
               href="<?= e($basePath) ?>pages/shop.php">Shop</a>

            <a class="<?= $current === 'builder.php' ? 'is-active' : '' ?>"
               href="<?= e($basePath) ?>outfits/builder.php">
                Outfit Builder
            </a>

            <a class="<?= $current === 'track_order.php' ? 'is-active' : '' ?>"
               href="<?= e($basePath) ?>pages/track_order.php">
                Track Order
            </a>

            <?php if ($loggedIn): ?>

                <a class="<?= $current === 'profile.php' ? 'is-active' : '' ?>"
                   href="<?= e($basePath) ?>pages/profile.php">
                    My Account
                </a>

                <?php if ($isAdmin): ?>
                    <a
                        class="<?= (
                            str_starts_with($current, 'dashboard') ||
                            str_starts_with($current, 'products') ||
                            str_starts_with($current, 'orders')
                        ) ? 'is-active' : '' ?>"
                        href="<?= e($basePath) ?>admin/dashboard.php">
                        Admin
                    </a>
                <?php endif; ?>

                <a href="<?= e($basePath) ?>auth/logout.php">Logout</a>

            <?php else: ?>

                <a href="<?= e($basePath) ?>auth/login.php">Login</a>
                <a href="<?= e($basePath) ?>auth/register.php">Join Us</a>

            <?php endif; ?>

        </nav>
    </header>

    <?php if ($flash): ?>
        <div
            class="flash flash-<?= e($flash['type'] ?? 'info') ?>"
            role="status"
        >
            <?= e($flash['message'] ?? '') ?>
        </div>
    <?php endif; ?>

    <main class="page-shell">
</body>
</html>
