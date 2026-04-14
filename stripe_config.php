<?php
declare(strict_types=1);

/**
 * Bettavaro Stripe Config
 *
 * Primary source:
 * - /public_html/private/stripe_env.php
 *
 * Optional fallback:
 * - environment variables
 *
 * Notes:
 * - Do not hardcode real Stripe secrets in this file.
 * - private/stripe_env.php should set values via putenv(...)
 * - This file exposes helper functions + backward-compatible globals
 */

if (!function_exists('bv_stripe_config_boot')) {
    function bv_stripe_config_boot(): void
    {
        static $booted = false;
        if ($booted) {
            return;
        }
        $booted = true;

        $root = dirname(__DIR__); // /public_html
        $privateFile = $root . '/private/stripe_env.php';

        if (is_file($privateFile)) {
            require_once $privateFile;
        }
    }
}

if (!function_exists('bv_stripe_env')) {
    function bv_stripe_env(string $key, ?string $default = null): ?string
    {
        bv_stripe_config_boot();

        $value = getenv($key);
        if ($value !== false && $value !== '') {
            return (string) $value;
        }

        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }

        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string) $_SERVER[$key];
        }

        return $default;
    }
}

if (!function_exists('bv_stripe_bool_env')) {
    function bv_stripe_bool_env(string $key, bool $default = false): bool
    {
        $value = strtolower(trim((string) (bv_stripe_env($key) ?? '')));
        if ($value === '') {
            return $default;
        }

        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }
}

if (!function_exists('bv_stripe_normalize_mode')) {
    function bv_stripe_normalize_mode(?string $mode): string
    {
        $mode = strtolower(trim((string) $mode));
        return $mode === 'live' ? 'live' : 'test';
    }
}

if (!function_exists('bv_stripe_mask_secret')) {
    function bv_stripe_mask_secret(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '[empty]';
        }

        $len = strlen($value);
        if ($len <= 10) {
            return str_repeat('*', $len);
        }

        return substr($value, 0, 7) . '...' . substr($value, -4);
    }
}

if (!function_exists('bv_stripe_log_path')) {
    function bv_stripe_log_path(): string
    {
        $custom = trim((string) (bv_stripe_env('BETTAVARO_STRIPE_LOG_PATH') ?? ''));
        if ($custom !== '') {
            return $custom;
        }

        $root = dirname(__DIR__); // /public_html
        $candidates = [
            $root . '/private/logs/stripe_config.log',
            dirname($root) . '/private_html/logs/stripe_config.log',
            dirname($root) . '/private_html/stripe_config.log',
            sys_get_temp_dir() . '/bettavaro_stripe_config.log',
        ];

        foreach ($candidates as $path) {
            $dir = dirname($path);
            if (is_dir($dir) && is_writable($dir)) {
                return $path;
            }
        }

        return sys_get_temp_dir() . '/bettavaro_stripe_config.log';
    }
}

if (!function_exists('bv_stripe_log')) {
    function bv_stripe_log(string $message, array $context = []): void
    {
        $safeContext = [];
        foreach ($context as $key => $value) {
            $keyStr = strtolower((string) $key);
            if (strpos($keyStr, 'secret') !== false || strpos($keyStr, 'key') !== false) {
                $safeContext[$key] = bv_stripe_mask_secret((string) $value);
            } else {
                $safeContext[$key] = $value;
            }
        }

        $line = '[' . date('Y-m-d H:i:s') . '] ' . $message;
        if ($safeContext !== []) {
            $json = json_encode($safeContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                $line .= ' ' . $json;
            }
        }
        $line .= PHP_EOL;

        try {
            @file_put_contents(bv_stripe_log_path(), $line, FILE_APPEND);
        } catch (Throwable $e) {
            // never break runtime because logging failed
        }
    }
}

if (!function_exists('bv_stripe_config')) {
    function bv_stripe_config(): array
    {
        static $config = null;
        if (is_array($config)) {
            return $config;
        }

        bv_stripe_config_boot();

        $mode = bv_stripe_normalize_mode(
            bv_stripe_env('BV_STRIPE_MODE')
            ?? bv_stripe_env('STRIPE_MODE')
            ?? 'test'
        );

        $testPublishable = trim((string) (bv_stripe_env('STRIPE_TEST_PUBLISHABLE_KEY') ?? ''));
        $testSecret      = trim((string) (bv_stripe_env('STRIPE_TEST_SECRET_KEY') ?? ''));
        $testWebhook     = trim((string) (bv_stripe_env('STRIPE_TEST_WEBHOOK_SECRET') ?? ''));

        $livePublishable = trim((string) (bv_stripe_env('STRIPE_LIVE_PUBLISHABLE_KEY') ?? ''));
        $liveSecret      = trim((string) (bv_stripe_env('STRIPE_LIVE_SECRET_KEY') ?? ''));
        $liveWebhook     = trim((string) (bv_stripe_env('STRIPE_LIVE_WEBHOOK_SECRET') ?? ''));

        $currency = strtoupper(trim((string) (bv_stripe_env('STRIPE_DEFAULT_CURRENCY', 'USD') ?? 'USD')));
        if ($currency === '') {
            $currency = 'USD';
        }

        $statementDescriptor = trim((string) (bv_stripe_env('STRIPE_STATEMENT_DESCRIPTOR') ?? ''));
        $successUrl = trim((string) (bv_stripe_env('STRIPE_SUCCESS_URL') ?? ''));
        $cancelUrl  = trim((string) (bv_stripe_env('STRIPE_CANCEL_URL') ?? ''));

        $activePublishable = $mode === 'live' ? $livePublishable : $testPublishable;
        $activeSecret      = $mode === 'live' ? $liveSecret : $testSecret;
        $activeWebhook     = $mode === 'live' ? $liveWebhook : $testWebhook;

        $config = [
            'mode' => $mode,
            'currency' => $currency,
            'statement_descriptor' => $statementDescriptor,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'debug' => bv_stripe_bool_env('STRIPE_DEBUG', true),
            'source_file' => dirname(__DIR__) . '/private/stripe_env.php',
            'test' => [
                'publishable_key' => $testPublishable,
                'secret_key' => $testSecret,
                'webhook_secret' => $testWebhook,
            ],
            'live' => [
                'publishable_key' => $livePublishable,
                'secret_key' => $liveSecret,
                'webhook_secret' => $liveWebhook,
            ],
            'active' => [
                'publishable_key' => $activePublishable,
                'secret_key' => $activeSecret,
                'webhook_secret' => $activeWebhook,
            ],
        ];

        return $config;
    }
}

if (!function_exists('bv_stripe_require_config')) {
    function bv_stripe_require_config(bool $requireWebhook = false): array
    {
        $config = bv_stripe_config();
        $mode = (string) ($config['mode'] ?? 'test');

        $publishable = trim((string) ($config['active']['publishable_key'] ?? ''));
        $secret = trim((string) ($config['active']['secret_key'] ?? ''));
        $webhook = trim((string) ($config['active']['webhook_secret'] ?? ''));

        if ($publishable === '') {
            bv_stripe_log('Missing Stripe publishable key', ['mode' => $mode]);
            throw new RuntimeException('Stripe publishable key is missing for mode: ' . $mode);
        }

        if ($secret === '') {
            bv_stripe_log('Missing Stripe secret key', ['mode' => $mode]);
            throw new RuntimeException('Stripe secret key is missing for mode: ' . $mode);
        }

        if ($requireWebhook && $webhook === '') {
            bv_stripe_log('Missing Stripe webhook secret', ['mode' => $mode]);
            throw new RuntimeException('Stripe webhook secret is missing for mode: ' . $mode);
        }

        return $config;
    }
}

if (!function_exists('bv_stripe_mode')) {
    function bv_stripe_mode(): string
    {
        return (string) (bv_stripe_config()['mode'] ?? 'test');
    }
}

if (!function_exists('bv_stripe_is_live')) {
    function bv_stripe_is_live(): bool
    {
        return bv_stripe_mode() === 'live';
    }
}

if (!function_exists('bv_stripe_is_test')) {
    function bv_stripe_is_test(): bool
    {
        return bv_stripe_mode() === 'test';
    }
}

if (!function_exists('bv_stripe_publishable_key')) {
    function bv_stripe_publishable_key(): string
    {
        $config = bv_stripe_require_config();
        return (string) ($config['active']['publishable_key'] ?? '');
    }
}

if (!function_exists('bv_stripe_secret_key')) {
    function bv_stripe_secret_key(): string
    {
        $config = bv_stripe_require_config();
        return (string) ($config['active']['secret_key'] ?? '');
    }
}

if (!function_exists('bv_stripe_webhook_secret')) {
    function bv_stripe_webhook_secret(): string
    {
        $config = bv_stripe_require_config(true);
        return (string) ($config['active']['webhook_secret'] ?? '');
    }
}

if (!function_exists('bv_stripe_debug_summary')) {
    function bv_stripe_debug_summary(): array
    {
        $config = bv_stripe_config();

        return [
            'mode' => (string) ($config['mode'] ?? 'test'),
            'currency' => (string) ($config['currency'] ?? 'USD'),
            'source_file' => (string) ($config['source_file'] ?? ''),
            'publishable_key' => bv_stripe_mask_secret((string) ($config['active']['publishable_key'] ?? '')),
            'secret_key' => bv_stripe_mask_secret((string) ($config['active']['secret_key'] ?? '')),
            'webhook_secret' => bv_stripe_mask_secret((string) ($config['active']['webhook_secret'] ?? '')),
            'debug' => !empty($config['debug']),
            'log_path' => bv_stripe_log_path(),
        ];
    }
}

/*
|--------------------------------------------------------------------------
| Backward-compatible globals
|--------------------------------------------------------------------------
| Keep these because older checkout / webhook files may still expect them.
*/
$GLOBALS['BV_STRIPE_CONFIG'] = bv_stripe_config();
$GLOBALS['BV_STRIPE_MODE'] = bv_stripe_mode();
$GLOBALS['BV_STRIPE_SECRET_KEY'] = bv_stripe_secret_key();
$GLOBALS['BV_STRIPE_PUBLISHABLE_KEY'] = bv_stripe_publishable_key();