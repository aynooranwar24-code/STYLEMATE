<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$basePath = '../';

if (empty($_SESSION['user_id'])) {
    flash_set('Please sign in to view your account.', 'error');
    redirect_to('../auth/login.php');
}

$userId = (int)$_SESSION['user_id'];

if ($userId < 1) {
    redirect_to('../auth/logout.php');
}

$errorMessage = '';
$successMessage = '';

/*
|--------------------------------------------------------------------------
| Update profile
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!csrf_is_valid(is_string($token) ? $token : null)) {
        $errorMessage = 'Your session expired. Please refresh the page and try again.';
    } else {
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $address = trim((string)($_POST['address'] ?? ''));

        if (
            $firstName === '' ||
            $lastName === '' ||
            $email === ''
        ) {
            $errorMessage = 'First name, last name and email are required.';
        } elseif (
            strlen($firstName) > 100 ||
            strlen($lastName) > 100 ||
            strlen($email) > 190 ||
            strlen($phone) > 30 ||
            strlen($address) > 2000
        ) {
            $errorMessage = 'Some information is too long.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Please enter a valid email address.';
        } else {
            try {
                $check = $conn->prepare("
                    SELECT user_id
                    FROM users
                    WHERE email = ?
                      AND user_id <> ?
                    LIMIT 1
                ");

                if (!$check) {
                    throw new RuntimeException('Could not check your email address.');
                }

                $check->bind_param('si', $email, $userId);
                $check->execute();

                $emailExists = $check->get_result()->num_rows > 0;
                $check->close();

                if ($emailExists) {
                    $errorMessage = 'This email address is already used by another account.';
                } else {
                    $stmt = $conn->prepare("
                        UPDATE users
                        SET
                            first_name = ?,
                            last_name = ?,
                            email = ?,
                            phone = ?,
                            address = ?
                        WHERE user_id = ?
                    ");

                    if (!$stmt) {
                        throw new RuntimeException('Could not update your profile.');
                    }

                    $stmt->bind_param(
                        'sssssi',
                        $firstName,
                        $lastName,
                        $email,
                        $phone,
                        $address,
                        $userId
                    );

                    if (!$stmt->execute()) {
                        throw new RuntimeException('Could not save your profile.');
                    }

                    $stmt->close();

                    $_SESSION['name'] = $firstName;

                    $successMessage = 'Your account information has been updated.';
                }

            } catch (Throwable $e) {
                error_log('STYLEMATE profile update error: ' . $e->getMessage());

                if ($errorMessage === '') {
                    $errorMessage = 'We could not update your account. Please try again.';
                }
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| Load account information
|--------------------------------------------------------------------------
*/

$user = null;
$orders = [];
$totalOrders = 0;
$totalSpent = 0.0;

try {
    $userStmt = $conn->prepare("
        SELECT
            user_id,
            first_name,
            last_name,
            email,
            phone,
            address,
            role,
            created_at
        FROM users
        WHERE user_id = ?
        LIMIT 1
    ");

    if (!$userStmt) {
        throw new RuntimeException('Could not load your account.');
    }

    $userStmt->bind_param('i', $userId);
    $userStmt->execute();

    $user = $userStmt->get_result()->fetch_assoc();
    $userStmt->close();

    if (!$user) {
        throw new RuntimeException('Your account could not be found.');
    }

    $ordersStmt = $conn->prepare("
        SELECT
            o.order_id,
            o.total_amount,
            o.order_status,
            o.created_at,
            (
                SELECT COALESCE(SUM(oi.quantity), 0)
                FROM orderitems oi
                WHERE oi.order_id = o.order_id
            ) AS item_count
        FROM orders o
        WHERE o.user_id = ?
        ORDER BY o.created_at DESC, o.order_id DESC
    ");

    if (!$ordersStmt) {
        throw new RuntimeException('Could not load your order history.');
    }

    $ordersStmt->bind_param('i', $userId);
    $ordersStmt->execute();

    $result = $ordersStmt->get_result();

    while ($order = $result->fetch_assoc()) {
        $order['total_amount'] = (float)$order['total_amount'];
        $order['item_count'] = (int)$order['item_count'];

        $totalOrders++;
        $totalSpent += $order['total_amount'];

        $orders[] = $order;
    }

    $ordersStmt->close();

} catch (Throwable $e) {
    error_log('STYLEMATE profile load error: ' . $e->getMessage());

    if ($errorMessage === '') {
        $errorMessage = 'Unable to load your account information. Please try again.';
    }
}

$fullName = trim(
    ($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')
);

$initial = strtoupper(
    substr((string)($user['first_name'] ?? 'U'), 0, 1)
);

$csrfToken = csrf_token();

page_header('My Account', $basePath, 'profile-page');
?>

<style>
.profile-edit-card {
    background: #fff;
    border: 1px solid #e9e4dc;
    padding: 28px;
    margin-bottom: 25px;
}

.profile-edit-card h2 {
    font-family: Georgia, serif;
    font-weight: 500;
    margin: 0 0 22px;
}

.profile-edit-form {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
}

.profile-edit-form .field {
    margin: 0;
}

.profile-edit-form .field.full {
    grid-column: 1 / -1;
}

.profile-edit-form label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 7px;
}

.profile-edit-form input,
.profile-edit-form textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 12px 13px;
    border: 1px solid #ded8cf;
    background: #fff;
    font: inherit;
}

.profile-edit-form textarea {
    min-height: 95px;
    resize: vertical;
}

.profile-edit-form button {
    grid-column: 1 / -1;
    justify-self: start;
}

.profile-message {
    padding: 14px 16px;
    margin-bottom: 20px;
    font-size: 14px;
}

.profile-message.error {
    background: #fff0ef;
    border: 1px solid #edc8c4;
    color: #a12b25;
}

.profile-message.success {
    background: #f1f7f0;
    border: 1px solid #cbdcc8;
    color: #42643e;
}

.profile-order-track {
    display: inline-block;
    margin-top: 12px;
    color: #806b55;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
}

@media(max-width: 650px) {
    .profile-edit-form {
        grid-template-columns: 1fr;
    }

    .profile-edit-form .field.full,
    .profile-edit-form button {
        grid-column: auto;
    }

    .profile-edit-card {
        padding: 20px;
    }
}
</style>

<section class="profile-page-section">
    <div class="container">

        <div class="page-heading">
            <span class="eyebrow">YOUR STYLEMATE ACCOUNT</span>
            <h1>My Account</h1>
            <p>Manage your account and keep track of your orders.</p>
        </div>

        <?php if ($errorMessage): ?>
            <div class="profile-message error">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <?php if ($successMessage): ?>
            <div class="profile-message success">
                <?= e($successMessage) ?>
            </div>
        <?php endif; ?>

        <?php if ($user): ?>

            <div class="profile-layout">

                <aside class="profile-sidebar">

                    <div class="profile-user-card">
                        <div class="profile-avatar">
                            <?= e($initial) ?>
                        </div>

                        <h2><?= e($fullName) ?></h2>

                        <p><?= e($user['email']) ?></p>

                        <span class="profile-role">
                            <?= e(ucfirst($user['role'] ?? 'customer')) ?>
                        </span>
                    </div>

                    <nav class="profile-navigation">

                        <a href="profile.php" class="active">
                            <i class="fas fa-user"></i>
                            My Account
                        </a>

                        <a href="cart.php">
                            <i class="fas fa-shopping-bag"></i>
                            Shopping Cart
                        </a>

                        <a href="wishlist.php">
                            <i class="fas fa-heart"></i>
                            My Wishlist
                        </a>

                        <a href="track_order.php">
                            <i class="fas fa-truck"></i>
                            Track Order
                        </a>

                        <a href="shop.php">
                            <i class="fas fa-store"></i>
                            Continue Shopping
                        </a>

                        <a href="../auth/logout.php" class="profile-logout-link">
                            <i class="fas fa-sign-out-alt"></i>
                            Logout
                        </a>

                    </nav>

                </aside>

                <div class="profile-main">

                    <div class="profile-welcome">
                        <h2>Welcome back, <?= e($user['first_name']) ?>!</h2>
                        <p>
                            Here is an overview of your STYLEMATE account.
                        </p>
                    </div>

                    <div class="profile-statistics">

                        <div class="profile-stat-card">
                            <span>Total Orders</span>
                            <strong><?= (int)$totalOrders ?></strong>
                        </div>

                        <div class="profile-stat-card">
                            <span>Total Spent</span>
                            <strong><?= number_format($totalSpent, 0) ?> IQD</strong>
                        </div>

                    </div>

                    <section class="profile-edit-card">

                        <span class="eyebrow">ACCOUNT DETAILS</span>
                        <h2>Edit Personal Information</h2>

                        <form method="POST" class="profile-edit-form">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= e($csrfToken) ?>"
                            >

                            <div class="field">
                                <label for="first_name">First Name *</label>
                                <input
                                    id="first_name"
                                    name="first_name"
                                    value="<?= e($user['first_name']) ?>"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="field">
                                <label for="last_name">Last Name *</label>
                                <input
                                    id="last_name"
                                    name="last_name"
                                    value="<?= e($user['last_name']) ?>"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="field full">
                                <label for="email">Email Address *</label>
                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    value="<?= e($user['email']) ?>"
                                    maxlength="190"
                                    required
                                >
                            </div>

                            <div class="field full">
                                <label for="phone">Phone Number</label>
                                <input
                                    type="tel"
                                    id="phone"
                                    name="phone"
                                    value="<?= e($user['phone'] ?? '') ?>"
                                    maxlength="30"
                                >
                            </div>

                            <div class="field full">
                                <label for="address">Address</label>
                                <textarea
                                    id="address"
                                    name="address"
                                    maxlength="2000"
                                ><?= e($user['address'] ?? '') ?></textarea>
                            </div>

                            <button class="btn" type="submit">
                                SAVE CHANGES
                            </button>

                        </form>

                    </section>

                    <section class="profile-orders-card">

                        <div class="profile-section-heading">
                            <div>
                                <span class="eyebrow">YOUR PURCHASES</span>
                                <h2>Order History</h2>
                            </div>

                            <span class="profile-order-count">
                                <?= (int)$totalOrders ?>
                                <?= $totalOrders === 1 ? 'Order' : 'Orders' ?>
                            </span>
                        </div>

                        <?php if (!$orders): ?>

                            <div class="profile-no-orders">
                                <i class="fas fa-box-open"></i>

                                <h3>No orders yet</h3>

                                <p>
                                    Your orders will appear here after
                                    you make your first purchase.
                                </p>

                                <a href="shop.php" class="btn btn-primary">
                                    Start Shopping
                                </a>
                            </div>

                        <?php else: ?>

                            <div class="profile-orders-list">

                                <?php foreach ($orders as $order): ?>

                                    <?php
                                    $status = trim(
                                        $order['order_status'] ?? 'Pending'
                                    );

                                    $statusClass = strtolower(
                                        preg_replace(
                                            '/[^a-z0-9]+/i',
                                            '-',
                                            $status
                                        )
                                    );
                                    ?>

                                    <article class="profile-order-item">

                                        <div class="profile-order-main">

                                            <div>
                                                <span class="profile-order-label">
                                                    ORDER NUMBER
                                                </span>

                                                <strong>
                                                    #<?= (int)$order['order_id'] ?>
                                                </strong>
                                            </div>

                                            <div>
                                                <span class="profile-order-label">
                                                    DATE
                                                </span>

                                                <strong>
                                                    <?= e(date(
                                                        'M d, Y',
                                                        strtotime($order['created_at'])
                                                    )) ?>
                                                </strong>
                                            </div>

                                            <div>
                                                <span class="profile-order-label">
                                                    ITEMS
                                                </span>

                                                <strong>
                                                    <?= (int)$order['item_count'] ?>
                                                </strong>
                                            </div>

                                            <div>
                                                <span class="profile-order-label">
                                                    TOTAL
                                                </span>

                                                <strong>
                                                    <?= money_iqd($order['total_amount']) ?>
                                                </strong>
                                            </div>

                                        </div>

                                        <div class="profile-order-footer">

                                            <span class="order-status <?= e($statusClass) ?>">
                                                <?= e($status) ?>
                                            </span>

                                            <a
                                                class="profile-order-track"
                                                href="track_order.php"
                                            >
                                                Track order
                                            </a>

                                        </div>

                                    </article>

                                <?php endforeach; ?>

                            </div>

                        <?php endif; ?>

                    </section>

                </div>

            </div>

        <?php endif; ?>

    </div>
</section>

<?php page_footer($basePath); ?>