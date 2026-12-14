<?php
/**
 * Cross-cutting security helpers shared by every entry point.
 */

const MIN_PASSWORD_LENGTH = 8;
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCKOUT_MINUTES = 15;
const SESSION_IDLE_TIMEOUT = 7200; // seconds

/** Never leak stack traces or paths to the browser, whatever php.ini says. */
function harden_runtime(): void {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
}

/** Baseline HTTP security headers (clickjacking, MIME sniffing, token leakage via Referer). */
function send_security_headers(): void {
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
}

/**
 * Verifies a password against the stored value.
 *
 * Bcrypt hashes are checked with password_verify(). A constant-time plain-text
 * comparison is accepted only for legacy rows that are not hashes yet, so the
 * hash string itself can never be used as a password.
 */
function password_matches(string $plain, ?string $stored): bool {
    if ($stored === null || $stored === '') {
        return false;
    }
    if (password_get_info($stored)['algo'] !== null) {
        return password_verify($plain, $stored);
    }
    return hash_equals($stored, $plain);
}

/** True when the stored value is a legacy plain-text password that should be re-hashed. */
function password_is_legacy(?string $stored): bool {
    return $stored !== null && $stored !== '' && password_get_info($stored)['algo'] === null;
}

function password_policy_error(string $password): ?string {
    if (strlen($password) < MIN_PASSWORD_LENGTH) {
        return 'A senha deve ter pelo menos ' . MIN_PASSWORD_LENGTH . ' caracteres.';
    }
    return null;
}

harden_runtime();
send_security_headers();
