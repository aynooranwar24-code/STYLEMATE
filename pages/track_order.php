
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$basePath = '../';

if (empty($_SESSION['track_order_csrf'])) {
    $_SESSION['track_order_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['track_order_csrf'];

$order = null;
$items = [];
$errorMessage = '';

$orderNumber = '';
$contact = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($csrfToken, $token)
    ) {
        $errorMessage = 'Your session expired. Please refresh the page and try again.';
    } else {
        $orderNumber = trim((string)($_POST['order_id'] ?? ''));
        $contact = trim((string)($_POST['contact'] ?? ''));

        if (
            $orderNumber === '' ||
            !ctype_digit($orderNumber) ||
            (int)$orderNumber < 1
        ) {
            $errorMessage = 'Please enter a valid order number.';
        } elseif ($contact === '' || strlen($contact) > 190) {
            $errorMessage = 'Please enter a valid email address or phone number.';
        } else {
            try {
                $orderId = (int)$orderNumber;
                $userId = !empty($_SESSION['user_id'])
                    ? (int)$_SESSION['user_id']
                    : 0;

                if ($userId > 0) {
                    $stmt = $conn->prepare("
                        SELECT
                            order_id,
                            user_id,
                            total_amount,
                            order_status,
                            customer_name,
                            customer_email,
                            customer_phone,
                            payment_method,
                            created_at
                        FROM orders
                        WHERE order_id = ?
                          AND (
                              user_id = ?
                              OR (
                                  user_id IS NULL
                                  AND (
                                      customer_email = ?
                                      OR customer_phone = ?
                                  )
                              )
                          )
                        LIMIT 1
                    ");

                    if (!$stmt) {
                        throw new RuntimeException('Could not search for this order.');
                    }

                    $stmt->bind_param(
                        'iiss',
                        $orderId,
                        $userId,
                        $contact,
                        $contact
                    );
                } else {
                    $stmt = $conn->prepare("
                        SELECT
                            order_id,
                            user_id,
                            total_amount,
                            order_status,
                            customer_name,
                            customer_email,
                            customer_phone,
                            payment_method,
                            created_at
                        FROM orders
                        WHERE order_id = ?
                          AND user_id IS NULL
                          AND (
                              customer_email = ?
                              OR customer_phone = ?
                          )
                        LIMIT 1
                    ");

                    if (!$stmt) {
                        throw new RuntimeException('Could not search for this order.');
                    }

                    $stmt->bind_param(
                        'iss',
                        $orderId,
                        $contact,
                        $contact
                    );
                }

                $stmt->execute();
                $order = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$order) {
                    throw new RuntimeException(
                        'We could not find an order matching those details.'
                    );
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
                    throw new RuntimeException('Could not load order items.');
                }

                $stmt->bind_param('i', $orderId);
                $stmt->execute();

                $result = $stmt->get_result();

                while ($row = $result->fetch_assoc()) {
                    $items[] = $row;
                }

                $stmt->close();

            } catch (Throwable $e) {
                if ($e instanceof RuntimeException) {
                    $errorMessage = $e->getMessage();
                } else {
                    $errorMessage = 'We could not search for your order. Please try again.';
                }

                error_log('STYLEMATE order tracking error: ' . $e->getMessage());
                $order = null;
            }
        }
    }
}

page_header('Track Your Order', $basePath, 'track-order-body');
?>

<style>
.track-order-content {
    width: calc(100% - 40px);
    max-width: 900px;
    margin: 42px auto 55px;
    color: #29251f;
}

.track-order-heading {
    text-align: center;
    margin: 0 auto 30px;
}

.track-order-heading .eyebrow {
    display: block;
    color: #987b60;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 2.5px;
    text-transform: uppercase;
    margin-bottom: 13px;
}

.track-order-heading h1 {
    font-family: Georgia, serif;
    font-size: 38px;
    font-weight: 400;
    line-height: 1.2;
    color: #29251f;
    margin: 0 0 13px;
}

.track-order-heading p {
    max-width: 600px;
    margin: 0 auto;
    color: #77716a;
    font-size: 14px;
    line-height: 1.8;
}

.track-order-card {
    max-width: 760px;
    margin: 0 auto;
    padding: 32px 38px;
    background: #fffdfa;
    border: 1px solid #e9e2d9;
    box-sizing: border-box;
}

.track-order-form {
    width: 100%;
    max-width: 520px;
    margin: 0 auto;
}

.track-order-form .field {
    margin-bottom: 19px;
}

.track-order-form label {
    display: block;
    margin-bottom: 9px;
    color: #39332d;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: .8px;
    text-transform: uppercase;
}

.track-order-form input {
    display: block;
    width: 100%;
    height: 52px;
    box-sizing: border-box;
    padding: 0 14px;
    border: 1px solid #ded6cc;
    border-radius: 0;
    outline: none;
    background: #fff;
    color: #29251f;
    font-family: inherit;
    font-size: 14px;
    transition: border-color .2s ease, box-shadow .2s ease;
}

.track-order-form input::placeholder {
    color: #a49b91;
}

.track-order-form input:focus {
    border-color: #a8947e;
    box-shadow: 0 0 0 3px rgba(168, 148, 126, .12);
}

.track-order-form button {
    display: block;
    width: 100%;
    min-height: 50px;
    margin-top: 8px;
    border: 1px solid #29251f;
    border-radius: 0;
    background: #29251f;
    color: #fff;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 1.3px;
    cursor: pointer;
    transition: background .2s ease, color .2s ease;
}

.track-order-form button:hover {
    background: #fffdfa;
    color: #29251f;
}

.track-order-error {
    max-width: 520px;
    margin: 0 auto 22px;
    padding: 13px 16px;
    box-sizing: border-box;
    border: 1px solid #edc8c4;
    background: #fff4f2;
    color: #a12b25;
    font-size: 13px;
    line-height: 1.6;
}

.tracked-order {
    max-width: 520px;
    margin: 30px auto 0;
    padding-top: 25px;
    border-top: 1px solid #e9e2d9;
}

.tracked-order-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
    padding-bottom: 20px;
    border-bottom: 1px solid #e9e2d9;
}

.tracked-order-header h2 {
    margin: 0 0 8px;
    color: #29251f;
    font-family: Georgia, serif;
    font-size: 24px;
    font-weight: 400;
}

.tracked-order-header p {
    margin: 0;
    color: #888078;
    font-size: 12px;
}

.tracked-order-status {
    display: inline-block;
    padding: 9px 13px;
    background: #f5f0e9;
    color: #705b48;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.tracked-order-items h3 {
    margin: 24px 0 12px;
    color: #29251f;
    font-family: Georgia, serif;
    font-size: 21px;
    font-weight: 400;
}

.tracked-order-item {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #eeeae4;
    color: #39332d;
    font-size: 13px;
}

.tracked-order-item strong {
    font-weight: 600;
}

.tracked-order-item small {
    display: block;
    margin-top: 6px;
    color: #888078;
    font-size: 11px;
    line-height: 1.6;
}

.tracked-order-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-top: 14px;
    padding-top: 18px;
    border-top: 1px solid #ded6cc;
    color: #29251f;
    font-size: 15px;
}

.tracked-order-total strong {
    font-size: 17px;
}

@media (max-width: 700px) {
    .track-order-content {
        width: calc(100% - 30px);
        margin: 32px auto 40px;
    }

    .track-order-heading {
        margin-bottom: 24px;
    }

    .track-order-heading h1 {
        font-size: 32px;
    }

    .track-order-heading p {
        font-size: 13px;
    }

    .track-order-card {
        padding: 25px 20px;
    }
}

@media (max-width: 420px) {
    .track-order-content {
        width: calc(100% - 24px);
    }

    .track-order-card {
        padding: 22px 15px;
    }

    .track-order-heading h1 {
        font-size: 29px;
    }

    .tracked-order-header h2 {
        font-size: 21px;
    }
}
</style>

<section class="track-order-content">

    <div class="track-order-heading">
        <span class="eyebrow">STYLEMATE ORDER SERVICE</span>

        <h1>Track Your Order</h1>

        <p>
            Enter your order number and the email address or phone number
            used at checkout.
        </p>
    </div>

    <div class="track-order-card">

        <?php if ($errorMessage): ?>
            <div class="track-order-error">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="track-order-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrfToken) ?>"
            >

            <div class="field">
                <label for="order_id">Order Number</label>

                <input
                    type="text"
                    id="order_id"
                    name="order_id"
                    value="<?= e($orderNumber) ?>"
                    placeholder="Example: 1001"
                    inputmode="numeric"
                    required
                >
            </div>

            <div class="field">
                <label for="contact">Email Address or Phone Number</label>

                <input
                    type="text"
                    id="contact"
                    name="contact"
                    value="<?= e($contact) ?>"
                    placeholder="Enter the contact used at checkout"
                    required
                >
            </div>

            <button class="btn" type="submit">
                FIND MY ORDER
            </button>

        </form>

        <?php if ($order): ?>

            <div class="tracked-order">

                <div class="tracked-order-header">
                    <div>
                        <h2>Order #<?= (int)$order['order_id'] ?></h2>

                        <p>
                            Placed on
                            <?= e(date('M d, Y', strtotime($order['created_at']))) ?>
                        </p>
                    </div>

                    <span class="tracked-order-status">
                        <?= e($order['order_status']) ?>
                    </span>
                </div>

                <div class="tracked-order-items">

                    <h3>Order Items</h3>

                    <?php foreach ($items as $item): ?>
                        <?php
                        $options = [];

                        if (!empty($item['size_name'])) {
                            $options[] = $item['size_name'];
                        }

                        if (!empty($item['color_name'])) {
                            $options[] = $item['color_name'];
                        }

                        $lineTotal = (float)$item['price'] * (int)$item['quantity'];
                        ?>

                        <div class="tracked-order-item">
                            <div>
                                <strong><?= e($item['product_name']) ?></strong>

                                <small>
                                    Quantity: <?= (int)$item['quantity'] ?>

                                    <?php if ($options): ?>
                                        · <?= e(implode(' / ', $options)) ?>
                                    <?php endif; ?>
                                </small>
                            </div>

                            <strong><?= money_iqd($lineTotal) ?></strong>
                        </div>
                    <?php endforeach; ?>

                    <div class="tracked-order-total">
                        <span>Order Total</span>
                        <strong><?= money_iqd($order['total_amount']) ?></strong>
                    </div>

                </div>
            </div>

        <?php endif; ?>

    </div>

</section>

<?php page_footer($basePath); ?>
