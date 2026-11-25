
<?php

require_once __DIR__ . '/config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $query = $pdo->prepare("
        SELECT password_hash
        FROM users
        WHERE email = :email
          AND role = 'customer'
        LIMIT 1
    ");

    $query->execute([':email' => $email]);
    $customer = $query->fetch();

    if ($customer && password_verify($password, $customer['password_hash'])) {
        echo "PASSWORD VERIFICATION SUCCESSFUL!";
    } else {
        echo "PASSWORD VERIFICATION FAILED.";
    }

    exit;
}
?>

<h2>PARAMS Customer Password Test</h2>

<form method="POST">
    <label>Registered email:</label><br>
    <input type="email" name="email" required><br><br>

    <label>Your customer account password:</label><br>
    <input type="password" name="password" required><br><br>

    <button type="submit">Test Password</button>
</form>

