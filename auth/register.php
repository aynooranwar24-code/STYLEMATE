
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$basePath = '../';
$error = '';
$success = '';

$firstName = '';
$lastName = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    $firstName = trim((string)($_POST['first_name'] ?? ''));
    $lastName = trim((string)($_POST['last_name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!csrf_is_valid(is_string($token) ? $token : null)) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } elseif ($firstName === '' || $lastName === '' || $email === '' || $password === '') {
        $error = 'Please complete all required fields.';
    } elseif (strlen($firstName) > 100 || strlen($lastName) > 100 || strlen($email) > 190) {
        $error = 'Some information is too long.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Your password must contain at least 8 characters.';
    } else {
        try {
            $stmt = $conn->prepare("
                SELECT user_id
                FROM users
                WHERE email = ?
                LIMIT 1
            ");

            if (!$stmt) {
                throw new RuntimeException('Could not check this email address.');
            }

            $stmt->bind_param('s', $email);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($exists) {
                $error = 'An account with this email already exists.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $role = 'customer';

                $stmt = $conn->prepare("
                    INSERT INTO users (
                        first_name,
                        last_name,
                        email,
                        password,
                        role
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                if (!$stmt) {
                    throw new RuntimeException('Could not create your account.');
                }

                $stmt->bind_param(
                    'sssss',
                    $firstName,
                    $lastName,
                    $email,
                    $passwordHash,
                    $role
                );

                if (!$stmt->execute()) {
                    throw new RuntimeException('Could not create your account.');
                }

                $stmt->close();

                $success = 'Your account has been created successfully. You can now sign in.';

                $firstName = '';
                $lastName = '';
                $email = '';
            }
        } catch (Throwable $e) {
            error_log('STYLEMATE registration error: ' . $e->getMessage());

            if ($error === '') {
                $error = 'We could not create your account. Please try again.';
            }
        }
    }
}

$csrfToken = csrf_token();

page_header('Create Account', $basePath, 'auth-page');
?>

<div class="auth-wrap">
    <div class="auth-art">
        <div class="auth-art-copy">
            <span>STYLEMATE</span>
            <p>Discover your style.<br>Define your moment.</p>
        </div>
    </div>

    <div class="auth-content">
        <div class="form-card">
            <span class="eyebrow">JOIN THE STYLEMATE COMMUNITY</span>
            <h1>Create account.</h1>

            <p class="form-note">
                Save your favourites and keep your style close.
            </p>

            <?php if ($error): ?>
                <div class="flash flash-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="flash flash-success">
                    <?= e($success) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-grid">
                    <div class="field">
                        <label for="first_name">First Name</label>
                        <input
                            id="first_name"
                            name="first_name"
                            maxlength="100"
                            value="<?= e($firstName) ?>"
                            autocomplete="given-name"
                            required
                        >
                    </div>

                    <div class="field">
                        <label for="last_name">Last Name</label>
                        <input
                            id="last_name"
                            name="last_name"
                            maxlength="100"
                            value="<?= e($lastName) ?>"
                            autocomplete="family-name"
                            required
                        >
                    </div>

                    <div class="field full">
                        <label for="email">Email Address</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="190"
                            value="<?= e($email) ?>"
                            autocomplete="email"
                            required
                        >
                    </div>

                    <div class="field full">
                        <label for="password">Password</label>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                        <small class="form-note">At least 8 characters.</small>
                    </div>
                </div>

                <button class="btn auth-submit" type="submit">
                    Create account ↗
                </button>
            </form>

            <p class="form-note auth-bottom-note">
                Already registered?
                <a class="text-link" href="login.php">Sign in</a>
            </p>
        </div>
    </div>
</div>

<?php page_footer($basePath); ?>
