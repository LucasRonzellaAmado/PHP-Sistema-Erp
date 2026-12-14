<?php
/**
 * Login page.
 *
 * Brute-force protection is stored server-side (failed attempts recorded in log_auditoria),
 * so clearing cookies or opening a new browser does not reset the counter.
 */
require_once 'include/session.php';
start_secure_session();
require_once 'include/csrf.php';
require_once 'include/conexao.php';
require_once 'include/auditoria.php';

$loginFailed = false;
$lockoutError = false;
csrf_token();

$clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
$submittedLogin = trim((string)($_POST['usuario'] ?? ''));

/** Counts recent failed logins from this IP or for this login name. */
function recent_failed_logins(mysqli $mysql, string $ip, string $login): int {
    $stmt = $mysql->prepare("SELECT COUNT(*) AS total FROM log_auditoria
                             WHERE acao = 'login_falha'
                               AND data_hora > NOW() - INTERVAL " . LOGIN_LOCKOUT_MINUTES . " MINUTE
                               AND (ip = ? OR detalhes = ?)");
    if (!$stmt) {
        error_log('[auth] Throttle query failed: ' . $mysql->error);
        return 0;
    }
    $loginDetail = 'login: ' . $login;
    $stmt->bind_param("ss", $ip, $loginDetail);
    $stmt->execute();
    return (int)$stmt->get_result()->fetch_assoc()['total'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['usuario'], $_POST['senha'])) {
    csrf_verify_form();

    if (recent_failed_logins($mysql, $clientIp, $submittedLogin) >= LOGIN_MAX_ATTEMPTS) {
        $lockoutError = true;
    } else {
        $stmt = $mysql->prepare("SELECT u.*, e.status AS empresa_status FROM usuarios u LEFT JOIN empresas e ON u.empresa_id = e.id WHERE u.usuario = ? LIMIT 1");
        $stmt->bind_param("s", $submittedLogin);
        $stmt->execute();
        $dbUser = $stmt->get_result()->fetch_assoc();

        $plainPassword = (string)$_POST['senha'];
        if ($dbUser) {
            $isPasswordValid = password_matches($plainPassword, $dbUser['senha']);
        } else {
            // Spend the same time as a real check so response timing does not reveal valid logins.
            password_verify($plainPassword, '$2y$12$/.OJSpZsyO5RXQ8/ILhz3uiR69ssaG07LVdPSCebrJjFPY9RP.dRS');
            $isPasswordValid = false;
        }

        $isUserActive = $dbUser && (
            !array_key_exists('status', $dbUser) ||
            in_array(strtolower((string)$dbUser['status']), ['1', 'ativo', 'active'], true)
        );

        $isCompanyActive = $dbUser && (
            strtolower((string)$dbUser['nivel']) === 'super_admin' ||
            strtolower((string)($dbUser['empresa_status'] ?? '')) === 'ativo'
        );

        if ($isPasswordValid && $isUserActive && $isCompanyActive) {
            if (password_is_legacy($dbUser['senha'])) {
                $newHash = password_hash($plainPassword, PASSWORD_DEFAULT);
                $stmtUpdate = $mysql->prepare("UPDATE usuarios SET senha = ? WHERE id = ?");
                $stmtUpdate->bind_param("si", $newHash, $dbUser['id']);
                $stmtUpdate->execute();
            }

            session_regenerate_id(true);
            unset($_SESSION['csrf_token']);

            $_SESSION['id']            = $dbUser['id'];
            $_SESSION['nome']          = $dbUser['nome'];
            $_SESSION['nivel']         = $dbUser['nivel'];
            $_SESSION['empresa_id']    = $dbUser['empresa_id'];
            $_SESSION['last_activity'] = time();
            audit_log($mysql, 'login_sucesso', 'usuarios', $dbUser['id']);

            $landingPages = ['super_admin' => 'empresas.php', 'entregador' => 'entregas.php'];
            header("Location: " . ($landingPages[strtolower($dbUser['nivel'])] ?? 'home.php'));
            exit;
        }

        $loginFailed = true;
        audit_log($mysql, 'login_falha', 'usuarios', $dbUser['id'] ?? null, 'login: ' . $submittedLogin, (int)($dbUser['empresa_id'] ?? 0));
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - NexusFlow</title>
    <link rel="stylesheet" href="assents/login.css">
</head>
<body>

    <div class="login">
        <img src="assents/Logo.png" alt="NexusFlow" class="login-logo">
        <h1>Entrar</h1>

        <?php if ($lockoutError): ?>
            <p style="color:#dc2626;">Muitas tentativas incorretas. Aguarde <?= LOGIN_LOCKOUT_MINUTES ?> minutos e tente novamente.</p>
        <?php elseif ($loginFailed): ?>
            <p style="color:#dc2626;">Usuário ou senha incorretos!</p>
        <?php endif; ?>

        <form action="" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <p>
                <label>Usuário</label><br>
                <input class="nome" type="text" name="usuario" required>
            </p>

            <p>
                <label>Senha</label><br>
                <input class="senha" type="password" name="senha" required>
            </p>

            <p>
                <button class="enviar" type="submit">Entrar</button>
            </p>
        </form>
    </div>

</body>
</html>
