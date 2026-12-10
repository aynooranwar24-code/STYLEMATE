<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$orderId = (int)($_SESSION['last_order_id'] ?? 0);
$isGuestOrder = !empty($_SESSION['last_order_guest']);
$userId = !empty($_SESSION['user_id'])
    ? (int)$_SESSION['user_id']
    : 0;

if ($orderId < 1) {
    flash_set('No recent order was found.', 'error');
    redirect_to('../index.php');
}

$order = null;
$items = [];

try {
    if ($isGuestOrder) {
        $stmt = $conn->prepare("
            SELECT
                order_id,
                user_id,
                total_amount,
                shipping_address,
                order_status,
                customer_name,
                customer_email,
                customer_phone,
                payment_method,
                created_at
            FROM orders
            WHERE order_id = ?
              AND user_id IS NULL
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not load your order.');
        }

        $stmt->bind_param('i', $orderId);

    } else {
        if ($userId < 1) {
            flash_set('Please sign in to view this order.', 'error');
            redirect_to('../auth/login.php');
        }

        $stmt = $conn->prepare("
            SELECT
                order_id,
                user_id,
                total_amount,
                shipping_address,
                order_status,
                customer_name,
                customer_email,
                customer_phone,
                payment_method,
                created_at
            FROM orders
            WHERE order_id = ?
              AND user_id = ?
            LIMIT 1
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not load your order.');
        }

        $stmt->bind_param('ii', $orderId, $userId);
    }

    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$order) {
        throw new RuntimeException('Order not found.');
    }

    $stmt = $conn->prepare("
        SELECT
            oi.quantity,
            oi.price,
            p.product_id,
            p.product_name,
            s.size_name,
            cl.color_name
        FROM orderitems oi
        INNER JOIN productvariants pv
            ON pv.variant_id = oi.variant_id
        INNER JOIN products p
            ON p.product_id = pv.product_id
        LEFT JOIN sizes s
            ON s.size_id = pv.size_id
        LEFT JOIN colors cl
            ON cl.color_id = pv.color_id
        WHERE oi.order_id = ?
        ORDER BY oi.order_item_id ASC
    ");

    if (!$stmt) {
        throw new RuntimeException('Could not load your order products.');
    }

    $stmt->bind_param('i', $orderId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
    }

    $stmt->close();

} catch (Throwable $e) {
    error_log('STYLEMATE order-success error: ' . $e->getMessage());

    flash_set('Could not display your order details.', 'error');
    redirect_to('../index.php');
}

$basePath = '../';
page_header('Order Confirmed', $basePath, 'order-success-page');
?>

<style>
.order-success-page {
    max-width: 900px;
    margin: 65px auto 90px;
    padding: 0 22px;
    color: #29251f;
}

.order-success-card {
    background: #fff;
    border: 1px solid #e9e4dc;
    padding: 45px;
    text-align: center;
}

.order-success-icon {
    width: 65px;
    height: 65px;
    margin: 0 auto 22px;
    border: 1px solid #9b8a70;
    border-radius: 50%;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 30px;
    color: #806b55;
}

.order-success-card h1 {
    font-family: Georgia, serif;
    font-size: 36px;
    font-weight: 500;
    margin: 0 0 12px;
}

.order-success-card > p {
    color: #777;
    font-size: 14px;
    line-height: 1.8;
}

.order-number {
    background: #f7f5f1;
    padding: 17px;
    margin: 28px 0;
}

.order-number span {
    display: block;
    color: #777;
    font-size: 12px;
    margin-bottom: 7px;
}

.order-number strong {
    font-size: 20px;
    letter-spacing: 1px;
}

.order-details {
    text-align: left;
    margin-top: 35px;
}

.order-details h2 {
    font-family: Georgia, serif;
    font-weight: 500;
    font-size: 23px;
    margin-bottom: 20px;
}

.success-product {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px 0;
    border-bottom: 1px solid #eeeae4;
}

.success-product img {
    width: 75px;
    height: 90px;
    object-fit: cover;
    background: #f4f1ec;
}

.success-product-info {
    flex: 1;
}

.success-product-info h3 {
    font-size: 14px;
    margin: 0 0 8px;
}

.success-product-info p {
    font-size: 12px;
    color: #777;
    margin: 5px 0;
}

.success-product-price {
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
}

.order-summary {
    margin-top: 22px;
    padding-top: 15px;
    border-top: 1px solid #ded8cf;
}

.order-summary-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 9px 0;
    font-size: 14px;
}

.order-summary-total {
    font-size: 18px;
    font-weight: 700;
}

.order-success-actions {
    display: flex;
    justify-content: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 35px;
}

.order-success-actions a {
    text-decoration: none;
}

.order-success-actions .btn-outline {
    border: 1px solid #29251f;
    color: #29251f;
    background: transparent;
}

@media(max-width: 600px) {
    .order-success-card {
        padding: 25px 18px;
    }

    .order-success-card h1 {
        font-size: 29px;
    }

    .success-product {
        align-items: flex-start;
    }
}
</style>

<section class="order-success-page">
    <div class="order-success-card">

        <div class="order-success-icon">✓</div>

        <span class="eyebrow">STYLEMATE</span>

        <h1>Thank you for your order.</h1>

        <p>
            Your order has been received successfully.
            We will contact you to confirm the delivery details.
        </p>

        <div class="order-number">
            <span>YOUR ORDER NUMBER</span>
            <strong>#<?= (int)$order['order_id'] ?></strong>
        </div>

        <div class="order-details">
            <h2>Order Details</h2>

            <?php foreach ($items as $item): ?>
                <?php
                $image = product_image(
                    $conn,
                    (int)$item['product_id']
                );

                $options = [];

                if (!empty($item['size_name'])) {
                    $options[] = $item['size_name'];
                }

                if (!empty($item['color_name'])) {
                    $options[] = $item['color_name'];
                }

                $lineTotal = (float)$item['price'] * (int)$item['quantity'];
                ?>

                <div class="success-product">
                    <img
                        src="../<?= e($image) ?>"
                        alt="<?= e($item['product_name']) ?>"
                    >

                    <div class="success-product-info">
                        <h3><?= e($item['product_name']) ?></h3>

                        <?php if ($options): ?>
                            <p><?= e(implode(' / ', $options)) ?></p>
                        <?php endif; ?>

                        <p>Quantity: <?= (int)$item['quantity'] ?></p>
                    </div>

                    <div class="success-product-price">
                        <?= money_iqd($lineTotal) ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="order-summary">
                <div class="order-summary-row">
                    <span>Status</span>
                    <strong><?= e($order['order_status']) ?></strong>
                </div>

                <div class="order-summary-row">
                    <span>Payment</span>
                    <strong><?= e($order['payment_method'] ?? 'Cash on Delivery') ?></strong>
                </div>

                <div class="order-summary-row">
                    <span>Order Date</span>
                    <strong>
                        <?= e(date('M d, Y', strtotime($order['created_at']))) ?>
                    </strong>
                </div>

                <div class="order-summary-row order-summary-total">
                    <span>Total</span>
                    <strong><?= money_iqd($order['total_amount']) ?></strong>
                </div>
            </div>
        </div>

        <div class="order-success-actions">
            <a class="btn" href="track_order.php">
                Track Your Order
            </a>

            <a class="btn btn-outline" href="shop.php">
                Continue Shopping
            </a>
        </div>

    </div>
</section>

<?php page_footer($basePath); ?>