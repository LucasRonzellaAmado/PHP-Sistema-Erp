<?php
/**
 * Authentication guard. Include at the top of every protected page.
 *
 * - Redirects anonymous users to the login page.
 * - Re-validates the user and company status on every request, so deactivated
 *   accounts are signed out immediately.
 * - Restricts super_admin users to the company management pages.
 * - Exposes the open cash register (if any) through the session.
 */
require_once __DIR__ . '/session.php';
start_secure_session();
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/auditoria.php';

// Pages under api/ and action/ live one directory below the application root.
$appRoot = in_array(basename(dirname($_SERVER['SCRIPT_NAME'])), ['api', 'action'], true) ? '../' : '';

if (!isset($_SESSION['id'])) {
    header("Location: {$appRoot}login.php");
    exit;
}

if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > SESSION_IDLE_TIMEOUT) {
    session_unset();
    session_destroy();
    header("Location: {$appRoot}login.php?erro=sessao_expirada");
    exit;
}
$_SESSION['last_activity'] = time();

require_once __DIR__ . '/conexao.php';

$stmtSessionUser = $mysql->prepare("SELECT u.nivel, u.status, u.empresa_id, e.status AS empresa_status, e.cliente_avulso_id
                                    FROM usuarios u LEFT JOIN empresas e ON u.empresa_id = e.id
                                    WHERE u.id = ?");
$stmtSessionUser->bind_param("i", $_SESSION['id']);
$stmtSessionUser->execute();
$sessionUser = $stmtSessionUser->get_result()->fetch_assoc();

$isUserActive = $sessionUser && (
    !array_key_exists('status', $sessionUser) ||
    in_array(strtolower((string)$sessionUser['status']), ['1', 'ativo', 'active'], true)
);

$isCompanyActive = $sessionUser && (
    strtolower((string)$sessionUser['nivel']) === 'super_admin' ||
    strtolower((string)($sessionUser['empresa_status'] ?? '')) === 'ativo'
);

if (!$isUserActive || !$isCompanyActive) {
    session_unset();
    session_destroy();
    header("Location: {$appRoot}login.php?erro=sessao_encerrada");
    exit;
}

$_SESSION['nivel'] = $sessionUser['nivel'];
$_SESSION['empresa_id'] = $sessionUser['empresa_id'];
$_SESSION['cliente_avulso_id'] = $sessionUser['cliente_avulso_id'];

const SUPER_ADMIN_PAGES = ['empresas.php', 'toggle_empresa_status.php'];
if (strtolower((string)$_SESSION['nivel']) === 'super_admin' && !in_array(basename($_SERVER['SCRIPT_NAME']), SUPER_ADMIN_PAGES, true)) {
    header("Location: {$appRoot}empresas.php");
    exit;
}

// Couriers only work with deliveries; every other page sends them back to the delivery board.
const COURIER_PAGES = ['entregas.php', 'atualizar_status_entrega.php', 'perfil.php', 'logout.php'];
if (strtolower((string)$_SESSION['nivel']) === 'entregador' && !in_array(basename($_SERVER['SCRIPT_NAME']), COURIER_PAGES, true)) {
    header("Location: {$appRoot}entregas.php");
    exit;
}

$_SESSION['caixa_aberto'] = false;
unset($_SESSION['id_caixa_atual']);

if (strtolower((string)$_SESSION['nivel']) !== 'super_admin') {
    $stmtOpenRegister = $mysql->prepare("SELECT id FROM controle_caixas WHERE status = 'Aberto' AND empresa_id = ? LIMIT 1");
    $stmtOpenRegister->bind_param("i", $_SESSION['empresa_id']);
    $stmtOpenRegister->execute();
    $openRegister = $stmtOpenRegister->get_result()->fetch_assoc();

    if ($openRegister) {
        $_SESSION['caixa_aberto'] = true;
        $_SESSION['id_caixa_atual'] = $openRegister['id'];
    }
}
