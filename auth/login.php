
<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$basePath = '../';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (!csrf_is_valid(is_string($token) ? $token : null)) {
        $error = 'Your session expired. Please refresh the page and try again.';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Please enter a valid email address and password.';
        } else {
            $stmt = $conn->prepare("
                SELECT user_id, first_name, last_name, email, password, role
                FROM users
                WHERE email = ?
                LIMIT 1
            ");

            if (!$stmt) {
                $error = 'We could not sign you in. Please try again.';
            } else {
                $stmt->bind_param('s', $email);
                $stmt->execute();
                $user = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                $validPassword = false;

                if ($user) {
                    $storedPassword = (string)$user['password'];
                    $passwordInfo = password_get_info($storedPassword);

                    if (!empty($passwordInfo['algo'])) {
                        $validPassword = password_verify($password, $storedPassword);
                    } else {
                        $validPassword = hash_equals($storedPassword, $password);
                    }
                }

                if ($user && $validPassword) {
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int)$user['user_id'];
                    $_SESSION['name'] = $user['first_name'];
                    $_SESSION['role'] = $user['role'] ?? 'customer';

                    if (empty(password_get_info((string)$user['password'])['algo'])) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $update = $conn->prepare("
                            UPDATE users
                            SET password = ?
                            WHERE user_id = ?
                        ");

                        if ($update) {
                            $userId = (int)$user['user_id'];
                            $update->bind_param('si', $newHash, $userId);
                            $update->execute();
                            $update->close();
                        }
                    }

                    unset($_SESSION['csrf_token']);
                    redirect_to('../index.php');
                } else {
                    $error = 'The email or password is incorrect.';
                }
            }
        }
    }
}

$csrfToken = csrf_token();

page_header('Sign In', $basePath, 'auth-page');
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
            <span class="eyebrow">WELCOME BACK</span>
            <h1>Sign in.</h1>

            <p class="form-note">
                Your STYLEMATE edit is waiting for you.
            </p>

            <?php if ($error): ?>
                <div class="flash flash-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="field">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        autocomplete="email"
                        value="<?= e($_POST['email'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <input
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button class="btn auth-submit" type="submit">
                    Sign in ↗
                </button>
            </form>

            <p class="form-note auth-bottom-note">
                New to STYLEMATE?
                <a class="text-link" href="register.php">Create an account</a>
            </p>
        </div>
    </div>
</div>

<?php page_footer($basePath); ?>
