<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

require_admin();

$basePath = '../';

$stats = [
    'products' => 0,
    'orders' => 0,
    'pending' => 0,
    'customers' => 0,
    'revenue' => 0
];

try {
    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM products
    ");

    $stats['products'] = (int)($result->fetch_assoc()['total'] ?? 0);

    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM orders
    ");

    $stats['orders'] = (int)($result->fetch_assoc()['total'] ?? 0);

    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM orders
        WHERE order_status = 'Pending'
    ");

    $stats['pending'] = (int)($result->fetch_assoc()['total'] ?? 0);

    $result = $conn->query("
        SELECT COUNT(*) AS total
        FROM users
        WHERE role = 'customer'
    ");

    $stats['customers'] = (int)($result->fetch_assoc()['total'] ?? 0);

    $result = $conn->query("
        SELECT COALESCE(SUM(total_amount), 0) AS total
        FROM orders
        WHERE order_status <> 'Cancelled'
    ");

    $stats['revenue'] = (float)($result->fetch_assoc()['total'] ?? 0);

} catch (Throwable $e) {
    error_log('STYLEMATE admin dashboard error: ' . $e->getMessage());
    flash_set('Some dashboard statistics could not be loaded.', 'error');
}

$recentOrders = [];

$result = $conn->query("
    SELECT
        o.order_id,
        o.total_amount,
        o.order_status,
        o.created_at,
        COALESCE(
            NULLIF(o.customer_name, ''),
            NULLIF(CONCAT(u.first_name, ' ', u.last_name), ''),
            'Guest Customer'
        ) AS customer_name
    FROM orders o
    LEFT JOIN users u
        ON u.user_id = o.user_id
    ORDER BY o.created_at DESC, o.order_id DESC
    LIMIT 6
");

if ($result) {
    $recentOrders = $result->fetch_all(MYSQLI_ASSOC);
}

page_header('Admin Dashboard', $basePath, 'admin-page');
?>

<style>
.admin-dashboard {
    padding: 55px 0 80px;
}

.admin-dashboard-heading {
    margin-bottom: 30px;
}

.admin-dashboard-heading h1 {
    font-family: var(--serif, Georgia, serif);
    font-size: 42px;
    font-weight: 500;
    margin: 8px 0;
}

.admin-dashboard-heading p {
    color: #777;
}

.admin-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin: 30px 0;
}

.admin-stat-card {
    background: #fff;
    border: 1px solid #e9e4dc;
    padding: 24px;
}

.admin-stat-card span {
    display: block;
    color: #777;
    font-size: 12px;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.admin-stat-card strong {
    display: block;
    font-family: Georgia, serif;
    font-size: 31px;
    font-weight: 500;
    margin-top: 12px;
    overflow-wrap: anywhere;
}

.admin-dashboard-section {
    background: #fff;
    border: 1px solid #e9e4dc;
    padding: 25px;
    margin-top: 25px;
}

.admin-dashboard-section h2 {
    font-family: Georgia, serif;
    font-size: 24px;
    font-weight: 500;
    margin: 0 0 20px;
}

.admin-quick-links {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.admin-quick-links a {
    text-decoration: none;
}

.admin-recent-table {
    width: 100%;
    border-collapse: collapse;
}

.admin-recent-table th,
.admin-recent-table td {
    text-align: left;
    padding: 13px 10px;
    border-bottom: 1px solid #eeeae4;
    font-size: 13px;
}

.admin-recent-table th {
    color: #777;
    font-weight: 600;
    text-transform: uppercase;
    font-size: 11px;
    letter-spacing: .6px;
}

.admin-status {
    display: inline-block;
    padding: 6px 9px;
    background: #f5f0e9;
    color: #6c5945;
    font-size: 11px;
    text-transform: uppercase;
}

@media(max-width: 850px) {
    .admin-stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 550px) {
    .admin-stats-grid {
        grid-template-columns: 1fr;
    }

    .admin-recent-table {
        min-width: 600px;
    }

    .admin-table-scroll {
        overflow-x: auto;
    }
}
</style>

<section class="admin-dashboard">
    <div class="container">

        <div class="admin-dashboard-heading">
            <span class="eyebrow">STORE MANAGEMENT</span>
            <h1>Admin Dashboard</h1>
            <p>Manage your STYLEMATE store and monitor recent activity.</p>
        </div>

        <div class="admin-quick-links">
            <a class="btn" href="products.php">Manage Products</a>
            <a class="btn btn-outline" href="orders.php">Manage Orders</a>
            <a class="btn btn-outline" href="../pages/shop.php">View Store</a>
        </div>

        <div class="admin-stats-grid">

            <div class="admin-stat-card">
                <span>Total Products</span>
                <strong><?= number_format($stats['products']) ?></strong>
            </div>

            <div class="admin-stat-card">
                <span>Total Orders</span>
                <strong><?= number_format($stats['orders']) ?></strong>
            </div>

            <div class="admin-stat-card">
                <span>Pending Orders</span>
                <strong><?= number_format($stats['pending']) ?></strong>
            </div>

            <div class="admin-stat-card">
                <span>Customers</span>
                <strong><?= number_format($stats['customers']) ?></strong>
            </div>

        </div>

        <div class="admin-stat-card">
            <span>Recorded Order Revenue (excluding cancelled orders)</span>
            <strong><?= money_iqd($stats['revenue']) ?></strong>
        </div>

        <section class="admin-dashboard-section">

            <h2>Recent Orders</h2>

            <?php if (!$recentOrders): ?>

                <p class="form-note">There are no orders yet.</p>

            <?php else: ?>

                <div class="admin-table-scroll">
                    <table class="admin-recent-table">

                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($recentOrders as $order): ?>
                                <tr>
                                    <td>#<?= (int)$order['order_id'] ?></td>

                                    <td><?= e($order['customer_name']) ?></td>

                                    <td>
                                        <?= e(date(
                                            'M d, Y',
                                            strtotime($order['created_at'])
                                        )) ?>
                                    </td>

                                    <td><?= money_iqd($order['total_amount']) ?></td>

                                    <td>
                                        <span class="admin-status">
                                            <?= e($order['order_status']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            class="text-link"
                                            href="orders.php"
                                        >
                                            View orders
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>

                    </table>
                </div>

            <?php endif; ?>

        </section>

    </div>
</section>

<?php page_footer($basePath); ?>
