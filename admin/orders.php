<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$basePath = '../';
$allowedStatuses = [
    'Pending',
    'Confirmed',
    'Processing',
    'Shipped',
    'Delivered',
    'Cancelled'
];

/*
|--------------------------------------------------------------------------
| Update order status
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!csrf_is_valid(is_string($token) ? $token : null)) {
        flash_set('Your session expired. Please try again.', 'error');
        redirect_to('orders.php');
    }

    $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
    $newStatus = trim((string)($_POST['order_status'] ?? ''));

    $orderId = (int)$orderId;

    if (
        $orderId < 1 ||
        !in_array($newStatus, $allowedStatuses, true)
    ) {
        flash_set('Invalid order or status.', 'error');
        redirect_to('orders.php');
    }

    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare("
            SELECT order_id, order_status
            FROM orders
            WHERE order_id = ?
            LIMIT 1
            FOR UPDATE
        ");

        if (!$stmt) {
            throw new RuntimeException('Could not load this order.');
        }

        $stmt->bind_param('i', $orderId);
        $stmt->execute();

        $order = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$order) {
            throw new RuntimeException('Order not found.');
        }

        $currentStatus = (string)$order['order_status'];

        if ($currentStatus === 'Cancelled' && $newStatus !== 'Cancelled') {
            throw new RuntimeException(
                'A cancelled order cannot be reopened automatically.'
            );
        }

        if (
            $newStatus === 'Cancelled' &&
            in_array($currentStatus, ['Shipped', 'Delivered'], true)
        ) {
            throw new RuntimeException(
                'A shipped or delivered order cannot be cancelled here.'
            );
        }

        if (
            $newStatus === 'Cancelled' &&
            $currentStatus !== 'Cancelled'
        ) {
            $restock = $conn->prepare("
                UPDATE productvariants pv
                INNER JOIN orderitems oi
                    ON oi.variant_id = pv.variant_id
                SET pv.stock_quantity = COALESCE(pv.stock_quantity, 0) + oi.quantity
                WHERE oi.order_id = ?
            ");

            if (!$restock) {
                throw new RuntimeException('Could not restore product stock.');
            }

            $restock->bind_param('i', $orderId);

            if (!$restock->execute()) {
                $restock->close();
                throw new RuntimeException('Could not restore product stock.');
            }

            $restock->close();
        }

        $update = $conn->prepare("
            UPDATE orders
            SET order_status = ?
            WHERE order_id = ?
        ");

        if (!$update) {
            throw new RuntimeException('Could not update order status.');
        }

        $update->bind_param('si', $newStatus, $orderId);

        if (!$update->execute()) {
            $update->close();
            throw new RuntimeException('Could not update order status.');
        }

        $update->close();

        $conn->commit();

        flash_set('Order status updated successfully.');

    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }

        error_log('STYLEMATE admin order update error: ' . $e->getMessage());

        flash_set(
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Could not update this order.',
            'error'
        );
    }

    redirect_to('orders.php');
}

/*
|--------------------------------------------------------------------------
| Load orders
|--------------------------------------------------------------------------
*/

$orders = [];

$result = $conn->query("
    SELECT
        o.order_id,
        o.user_id,
        o.total_amount,
        o.shipping_address,
        o.order_status,
        o.customer_name,
        o.customer_email,
        o.customer_phone,
        o.payment_method,
        o.created_at,

        COALESCE(
            NULLIF(o.customer_name, ''),
            NULLIF(CONCAT(u.first_name, ' ', u.last_name), ''),
            'Guest Customer'
        ) AS display_name,

        COALESCE(
            NULLIF(o.customer_email, ''),
            u.email,
            ''
        ) AS display_email,

        COALESCE(
            NULLIF(o.customer_phone, ''),
            u.phone,
            ''
        ) AS display_phone,

        (
            SELECT COALESCE(SUM(oi.quantity), 0)
            FROM orderitems oi
            WHERE oi.order_id = o.order_id
        ) AS item_count,

        (
            SELECT GROUP_CONCAT(
                CONCAT(p.product_name, ' × ', oi.quantity)
                ORDER BY oi.order_item_id
                SEPARATOR ', '
            )
            FROM orderitems oi
            INNER JOIN productvariants pv
                ON pv.variant_id = oi.variant_id
            INNER JOIN products p
                ON p.product_id = pv.product_id
            WHERE oi.order_id = o.order_id
        ) AS item_summary

    FROM orders o
    LEFT JOIN users u
        ON u.user_id = o.user_id
    ORDER BY o.created_at DESC, o.order_id DESC
");

if ($result) {
    $orders = $result->fetch_all(MYSQLI_ASSOC);
}

$csrfToken = csrf_token();

page_header('Manage Orders', $basePath, 'admin-page');
?>

<style>
.admin-orders-page {
    padding: 50px 0 80px;
}

.admin-orders-heading {
    margin-bottom: 28px;
}

.admin-orders-heading h1 {
    font-family: Georgia, serif;
    font-size: 42px;
    font-weight: 500;
    margin: 8px 0;
}

.admin-orders-heading p {
    color: #777;
}

.admin-orders-table-wrap {
    overflow-x: auto;
    background: #fff;
    border: 1px solid #e9e4dc;
}

.admin-orders-table {
    width: 100%;
    min-width: 1050px;
    border-collapse: collapse;
}

.admin-orders-table th,
.admin-orders-table td {
    padding: 15px 13px;
    text-align: left;
    vertical-align: top;
    border-bottom: 1px solid #eeeae4;
    font-size: 13px;
}

.admin-orders-table th {
    background: #f7f5f1;
    color: #6d6256;
    font-size: 11px;
    letter-spacing: .7px;
    text-transform: uppercase;
}

.admin-order-customer strong {
    display: block;
    margin-bottom: 5px;
}

.admin-order-customer small,
.admin-order-items small {
    display: block;
    color: #777;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.admin-order-address {
    max-width: 230px;
    white-space: pre-line;
    color: #777;
    line-height: 1.6;
}

.admin-order-update {
    display: flex;
    gap: 7px;
    min-width: 190px;
}

.admin-order-update select {
    min-width: 115px;
    padding: 8px;
    border: 1px solid #ded8cf;
    background: #fff;
}

.admin-order-update button {
    padding: 8px 10px;
    border: 0;
    background: #29251f;
    color: #fff;
    cursor: pointer;
}

.admin-order-status {
    display: inline-block;
    background: #f5f0e9;
    color: #6c5945;
    padding: 6px 9px;
    font-size: 11px;
    text-transform: uppercase;
    white-space: nowrap;
}

.admin-orders-empty {
    padding: 35px;
    text-align: center;
    color: #777;
}

@media(max-width: 600px) {
    .admin-orders-heading h1 {
        font-size: 32px;
    }
}
</style>

<section class="admin-orders-page">
    <div class="container">

        <div class="admin-orders-heading">
            <span class="eyebrow">STORE MANAGEMENT</span>
            <h1>Orders</h1>
            <p>Review customer orders and manage their status.</p>
        </div>

        <div class="admin-quick-links" style="margin-bottom:22px">
            <a class="btn btn-outline" href="dashboard.php">Dashboard</a>
            <a class="btn btn-outline" href="products.php">Manage Products</a>
        </div>

        <div class="admin-orders-table-wrap">

            <?php if (!$orders): ?>

                <div class="admin-orders-empty">
                    There are no orders yet.
                </div>

            <?php else: ?>

                <table class="admin-orders-table">

                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Products</th>
                            <th>Total</th>
                            <th>Delivery Details</th>
                            <th>Status</th>
                            <th>Update</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($orders as $order): ?>

                            <tr>

                                <td>
                                    <strong>#<?= (int)$order['order_id'] ?></strong>

                                    <small>
                                        <?= e(date(
                                            'M d, Y',
                                            strtotime($order['created_at'])
                                        )) ?>
                                    </small>

                                    <small>
                                        <?= $order['user_id'] === null
                                            ? 'Guest order'
                                            : 'Registered customer' ?>
                                    </small>
                                </td>

                                <td class="admin-order-customer">
                                    <strong><?= e($order['display_name']) ?></strong>

                                    <?php if ($order['display_email'] !== ''): ?>
                                        <small><?= e($order['display_email']) ?></small>
                                    <?php endif; ?>

                                    <?php if ($order['display_phone'] !== ''): ?>
                                        <small><?= e($order['display_phone']) ?></small>
                                    <?php endif; ?>
                                </td>

                                <td class="admin-order-items">
                                    <strong>
                                        <?= (int)$order['item_count'] ?> item(s)
                                    </strong>

                                    <small>
                                        <?= e($order['item_summary'] ?? 'No item details') ?>
                                    </small>
                                </td>

                                <td>
                                    <strong><?= money_iqd($order['total_amount']) ?></strong>

                                    <small>
                                        <?= e($order['payment_method'] ?? 'Cash on Delivery') ?>
                                    </small>
                                </td>

                                <td class="admin-order-address">
                                    <?= e($order['shipping_address'] ?? '') ?>
                                </td>

                                <td>
                                    <span class="admin-order-status">
                                        <?= e($order['order_status'] ?? 'Pending') ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if (($order['order_status'] ?? '') === 'Cancelled'): ?>

                                        <span class="form-note">
                                            Cancelled orders cannot be reopened.
                                        </span>

                                    <?php else: ?>

                                        <form
                                            method="POST"
                                            class="admin-order-update"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="order_id"
                                                value="<?= (int)$order['order_id'] ?>"
                                            >

                                            <select name="order_status" required>

                                                <?php foreach ($allowedStatuses as $status): ?>

                                                    <?php
                                                    if (
                                                        $status === 'Cancelled' &&
                                                        in_array(
                                                            $order['order_status'],
                                                            ['Shipped', 'Delivered'],
                                                            true
                                                        )
                                                    ) {
                                                        continue;
                                                    }
                                                    ?>

                                                    <option
                                                        value="<?= e($status) ?>"
                                                        <?= $status === $order['order_status']
                                                            ? 'selected'
                                                            : '' ?>
                                                    >
                                                        <?= e($status) ?>
                                                    </option>

                                                <?php endforeach; ?>

                                            </select>

                                            <button type="submit">Save</button>

                                        </form>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php endif; ?>

        </div>

    </div>
</section>

<?php page_footer($basePath); ?>
