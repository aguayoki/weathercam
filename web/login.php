<?php
// login.php
require_once 'auth.php';

if (!file_exists(__DIR__ . '/database.sqlite')) {
    header("Location: install.php");
    exit;
}

$db = get_db();
$cfg_logo = $db->query("SELECT value FROM config WHERE key = 'logo_url'")->fetchColumn();
$active_logo = (!empty($cfg_logo) && (filter_var($cfg_logo, FILTER_VALIDATE_URL) || file_exists(__DIR__ . '/' . ltrim($cfg_logo, '/'))))
    ? $cfg_logo
    : 'assets/img/logo-default.svg';

$error = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $db->prepare("SELECT value FROM config WHERE key = 'admin_pass'");
    $stmt->execute();
    $hash = $stmt->fetchColumn();

    if ($hash && password_verify($_POST['password'] ?? '', $hash)) {
        $_SESSION['admin_logged'] = true;
        header("Location: admin.php");
        exit;
    } else {
        $error = "Contraseña incorrecta.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | WeatherCam Admin</title>
    <link rel="icon" href="assets/img/logo-default.svg" type="image/svg+xml">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #121212; display: flex; align-items: center; height: 100vh; }
        .login-card { max-width: 400px; width: 100%; margin: auto; background: #1e1e1e; border: 1px solid #333; color: white; }
    </style>
</head>
<body>
    <div class="card login-card p-4 shadow">
        <div class="text-center mb-3">
            <img src="<?php echo htmlspecialchars($active_logo); ?>" alt="Logo" height="48" style="border-radius:8px;">
        </div>
        <h3 class="text-center mb-4">Administración</h3>
        <?php if($error): ?> <div class="alert alert-danger small"><?php echo htmlspecialchars($error); ?></div> <?php endif; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label">Contraseña</label>
                <input type="password" name="password" class="form-control bg-dark text-white border-secondary" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100">Entrar</button>
        </form>
    </div>
</body>
</html>
