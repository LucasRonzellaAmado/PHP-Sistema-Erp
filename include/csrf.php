<?php
/**
 * CSRF protection based on the synchronizer token pattern (one token per session).
 */

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): void {
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

/** Accepts the token from a form field or from the X-CSRF-Token header (fetch requests). */
function csrf_token_is_valid(): bool {
    $submitted = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return !empty($_SESSION['csrf_token']) && !empty($submitted) && hash_equals($_SESSION['csrf_token'], $submitted);
}

/** For classic POST forms: aborts with a readable message. */
function csrf_verify_form(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_token_is_valid()) {
        http_response_code(403);
        exit('Sessão expirada ou requisição inválida. Recarregue a página e tente novamente.');
    }
}

/** For JSON endpoints: aborts with a JSON error (both response key conventions are kept for the existing front-end). */
function csrf_verify_json(): void {
    if (!csrf_token_is_valid()) {
        http_response_code(403);
        $message = 'Sessão expirada, recarregue a página.';
        echo json_encode(['sucesso' => false, 'success' => false, 'mensagem' => $message, 'message' => $message]);
        exit;
    }
}
