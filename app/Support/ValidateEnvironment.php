<?php

namespace App\Support;

use RuntimeException;

class ValidateEnvironment
{
    /**
     * Refuse to boot in production when critical configuration is missing or unsafe.
     */
    public static function assertProductionReady(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $errors = [];

        if (empty(config('app.key'))) {
            $errors[] = 'APP_KEY is not set. Run: php artisan key:generate';
        }

        if (config('app.debug')) {
            $errors[] = 'APP_DEBUG must be false in production.';
        }

        if (empty(config('app.url')) || config('app.url') === 'http://localhost') {
            $errors[] = 'APP_URL must be set to your production HTTPS URL.';
        }

        $connection = config('database.default');
        $dbConfig   = config("database.connections.{$connection}", []);

        if (empty($dbConfig['database'] ?? null)) {
            $errors[] = 'DB_DATABASE is not set.';
        }

        if (empty($dbConfig['username'] ?? null)) {
            $errors[] = 'DB_USERNAME is not set.';
        }

        if (! array_key_exists('password', $dbConfig) || $dbConfig['password'] === null || $dbConfig['password'] === '') {
            $errors[] = 'DB_PASSWORD must be set in production (empty passwords are not allowed).';
        }

        if (in_array($connection, ['mysql', 'mariadb'], true)) {
            $sslRequired = filter_var(env('DB_SSL_REQUIRED', true), FILTER_VALIDATE_BOOLEAN);
            if ($sslRequired && empty(env('MYSQL_ATTR_SSL_CA'))) {
                $errors[] = 'MySQL TLS is required in production. Set MYSQL_ATTR_SSL_CA, or set DB_SSL_REQUIRED=false only for private-network database hosts.';
            }
        }

        if (config('ai.provider') === 'openai' && empty(config('ai.openai.api_key'))) {
            $errors[] = 'OPENAI_API_KEY is required when AI_PROVIDER=openai.';
        }

        if ($errors !== []) {
            throw new RuntimeException(
                "Production environment validation failed:\n- " . implode("\n- ", $errors)
            );
        }
    }
}
