<?php
/**
 * Database bootstrap.
 *
 * Loads credentials from a .env file located one level above the web root
 * (never inside the public directory) and exposes the shared $mysql connection.
 */

$envPath = __DIR__ . '/../../.env';
if (!file_exists($envPath)) {
    error_log('[db] .env file not found at ' . $envPath);
    die('Arquivo de configuração .env não encontrado. Copie .env.example para .env, preencha os dados de conexão e coloque o arquivo um nível ACIMA da pasta do site (fora da raiz pública), nunca dentro dela.');
}

foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $_ENV[trim($key)] = trim($value);
}

$mysql = new mysqli(
    $_ENV['DB_HOST'],
    $_ENV['DB_USER'],
    $_ENV['DB_PASS'],
    $_ENV['DB_NAME'],
    isset($_ENV['DB_PORT']) ? (int)$_ENV['DB_PORT'] : 3306
);

if ($mysql->connect_error) {
    error_log('[db] Connection failed: ' . $mysql->connect_error);
    die('Não foi possível conectar ao banco de dados. Tente novamente em instantes.');
}

$mysql->set_charset('utf8mb4');
