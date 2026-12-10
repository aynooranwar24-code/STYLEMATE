<?php
// pages/add_to_wishlist.php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('shop.php');
    exit;
}

$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

if (!$productId || $productId < 1) {
    flash_set('Invalid product.');
    redirect_to('shop.php');
    exit;
}

try {
    // Check that the product exists.
    $productStmt = $conn->prepare(
        "SELECT product_id FROM products WHERE product_id = ? LIMIT 1"
    );
    $productStmt->bind_param('i', $productId);
    $productStmt->execute();
    $product = $productStmt->get_result()->fetch_assoc();
    $productStmt->close();

    if (!$product) {
        throw new Exception('This product could not be found.');
    }

    // Guest wishlist: save product IDs in the session.
    if (empty($_SESSION['user_id'])) {
        if (!isset($_SESSION['guest_wishlist']) ||
            !is_array($_SESSION['guest_wishlist'])) {
            $_SESSION['guest_wishlist'] = [];
        }

        $guestWishlist = array_map(
            'intval',
            $_SESSION['guest_wishlist']
        );

        if (!in_array($productId, $guestWishlist, true)) {
            $_SESSION['guest_wishlist'][] = $productId;
            flash_set('Product added to your wishlist.');
        } else {
            flash_set('This product is already in your wishlist.');
        }

        redirect_to('wishlist.php');
        exit;
    }

    // Logged-in user's wishlist.
    $userId = (int) $_SESSION['user_id'];

    $wishlistStmt = $conn->prepare(
        "SELECT wishlist_id
         FROM wishlists
         WHERE user_id = ?
         LIMIT 1"
    );
    $wishlistStmt->bind_param('i', $userId);
    $wishlistStmt->execute();
    $wishlist = $wishlistStmt->get_result()->fetch_assoc();
    $wishlistStmt->close();

    if ($wishlist) {
        $wishlistId = (int) $wishlist['wishlist_id'];
    } else {
        $createStmt = $conn->prepare(
            "INSERT INTO wishlists (user_id) VALUES (?)"
        );
        $createStmt->bind_param('i', $userId);
        $createStmt->execute();
        $wishlistId = (int) $conn->insert_id;
        $createStmt->close();
    }

    // Prevent duplicate wishlist entries.
    $checkStmt = $conn->prepare(
        "SELECT wishlist_item_id
         FROM wishlistitems
         WHERE wishlist_id = ? AND product_id = ?
         LIMIT 1"
    );
    $checkStmt->bind_param('ii', $wishlistId, $productId);
    $checkStmt->execute();
    $existingItem = $checkStmt->get_result()->fetch_assoc();
    $checkStmt->close();

    if ($existingItem) {
        flash_set('This product is already in your wishlist.');
    } else {
        $insertStmt = $conn->prepare(
            "INSERT INTO wishlistitems (wishlist_id, product_id)
             VALUES (?, ?)"
        );
        $insertStmt->bind_param('ii', $wishlistId, $productId);
        $insertStmt->execute();
        $insertStmt->close();

        flash_set('Product added to your wishlist.');
    }

    redirect_to('wishlist.php');
    exit;

} catch (Throwable $e) {
    flash_set('Unable to update your wishlist. Please try again.');
    redirect_to('shop.php');
    exit;
}