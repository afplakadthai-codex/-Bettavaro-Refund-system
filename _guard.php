<?php
declare(strict_types=1);

/**
 * /admin/_guard.php
 * Central guard layer for admin pages/actions/APIs
 */

$adminPermissionCandidates = [
    __DIR__ . '/permission.php',
    dirname(__DIR__) . '/include/permission.php',
    dirname(__DIR__) . '/includes/permission.php',
];

$adminPermissionLoaded = false;
foreach ($adminPermissionCandidates as $adminPermissionFile) {
    if (is_file($adminPermissionFile)) {
        require_once $adminPermissionFile;
        $adminPermissionLoaded = true;
        break;
    }
}

if (!$adminPermissionLoaded) {
    throw new RuntimeException(
        'permission.php not found. Checked: ' . implode(' | ', $adminPermissionCandidates)
    );
}

if (!defined('ADMIN_GUARD_LOADED')) {
    define('ADMIN_GUARD_LOADED', true);

    if (!headers_sent()) {
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
    }

    if (!function_exists('admin_request_method')) {
        function admin_request_method(): string
        {
            return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        }
    }

    if (!function_exists('admin_is_post')) {
        function admin_is_post(): bool
        {
            return admin_request_method() === 'POST';
        }
    }

    if (!function_exists('admin_csrf_value')) {
        function admin_csrf_value(): string
        {
            if (function_exists('admin_csrf_token')) {
                return admin_csrf_token();
            }
            return '';
        }
    }

    if (!function_exists('admin_csrf_input')) {
        function admin_csrf_input(string $field = 'csrf_token'): string
        {
            $token = admin_csrf_value();
            if ($token === '') {
                return '';
            }

            return '<input type="hidden" name="' . htmlspecialchars($field, ENT_QUOTES, 'UTF-8') . '" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
        }
    }

    if (!function_exists('admin_require_request_csrf')) {
        function admin_require_request_csrf(string $field = 'csrf_token'): void
        {
            $token = null;

            if (isset($_POST[$field]) && is_string($_POST[$field])) {
                $token = $_POST[$field];
            } elseif (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
                $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
            }

            if (function_exists('admin_require_csrf')) {
                admin_require_csrf($token);
                return;
            }

            if (function_exists('admin_verify_csrf') && !admin_verify_csrf($token)) {
                http_response_code(403);
                exit('Invalid CSRF token');
            }
        }
    }

    if (!function_exists('admin_current_script')) {
        function admin_current_script(): string
        {
            $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
            return $script !== '' ? basename($script) : '';
        }
    }

    if (!function_exists('admin_redirect')) {
        function admin_redirect(string $to): void
        {
            if (function_exists('admin_safe_redirect')) {
                $to = admin_safe_redirect($to);
            }

            header('Location: ' . $to);
            exit;
        }
    }

    if (!function_exists('admin_redirect_back')) {
        function admin_redirect_back(string $fallback = '/admin/index.php'): void
        {
            $target = (string)($_SERVER['HTTP_REFERER'] ?? '');

            if ($target === '') {
                $target = $fallback;
            }

            if (function_exists('admin_safe_redirect')) {
                $target = admin_safe_redirect($target);
            }

            header('Location: ' . $target);
            exit;
        }
    }

    if (!function_exists('admin_page')) {
        function admin_page(array $options = []): void
        {
            $defaults = [
                'require_login'   => true,
                'roles'           => [],
                'permission'      => '',
                'permissions_any' => [],
                'permissions_all' => [],
            ];

            $options = array_merge($defaults, $options);

            if (!empty($options['require_login']) && function_exists('admin_require_login')) {
                admin_require_login();
            }

            if (!empty($options['roles']) && is_array($options['roles']) && function_exists('admin_require_roles')) {
                admin_require_roles($options['roles']);
            }

            if (!empty($options['permission']) && is_string($options['permission'])) {
                if (function_exists('admin_require_permission')) {
                    admin_require_permission($options['permission']);
                } elseif (!admin_can($options['permission'])) {
                    admin_forbidden('You do not have permission to access this page.');
                }
            }

            if (!empty($options['permissions_any']) && is_array($options['permissions_any']) && function_exists('admin_require_any_permission')) {
                admin_require_any_permission($options['permissions_any']);
            }

            if (!empty($options['permissions_all']) && is_array($options['permissions_all']) && function_exists('admin_require_all_permissions')) {
                admin_require_all_permissions($options['permissions_all']);
            }

            if (function_exists('admin_is_enabled') && !admin_is_enabled()) {
                admin_forbidden('Your admin account is disabled.');
            }
        }
    }

    if (!function_exists('admin_post_action')) {
        function admin_post_action(array $options = []): void
        {
            $defaults = [
                'require_login'   => true,
                'csrf'            => true,
                'csrf_field'      => 'csrf_token',
                'roles'           => [],
                'permission'      => '',
                'permissions_any' => [],
                'permissions_all' => [],
            ];

            $options = array_merge($defaults, $options);

            if (!admin_is_post()) {
                http_response_code(405);
                exit('Method Not Allowed');
            }

            admin_page($options);

            if (!empty($options['csrf'])) {
                admin_require_request_csrf((string)$options['csrf_field']);
            }
        }
    }

    if (!function_exists('admin_guard_boot')) {
        function admin_guard_boot(array $options = []): void
        {
            admin_page($options);
        }
    }

    if (!function_exists('admin_guard_page')) {
        function admin_guard_page(array $options = []): void
        {
            admin_page($options);
        }
    }

    if (!function_exists('admin_guard_post')) {
        function admin_guard_post(array $options = []): void
        {
            admin_post_action($options);
        }
    }

    if (!function_exists('admin_guard_api')) {
        function admin_guard_api(array $options = []): void
        {
            $defaults = [
                'require_login'   => true,
                'csrf'            => false,
                'csrf_field'      => 'csrf_token',
                'roles'           => [],
                'permission'      => '',
                'permissions_any' => [],
                'permissions_all' => [],
            ];

            $options = array_merge($defaults, $options);

            if (!headers_sent()) {
                header('Content-Type: application/json; charset=UTF-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            }

            if (admin_is_post()) {
                admin_post_action($options);
            } else {
                admin_page($options);
            }
        }
    }

    if (!function_exists('admin_guard_csrf_input')) {
        function admin_guard_csrf_input(string $field = 'csrf_token'): string
        {
            return admin_csrf_input($field);
        }
    }

    if (!function_exists('admin_guard_csrf_value')) {
        function admin_guard_csrf_value(): string
        {
            return admin_csrf_value();
        }
    }

    if (!function_exists('admin_guard_redirect')) {
        function admin_guard_redirect(string $to): void
        {
            admin_redirect($to);
        }
    }

    if (!function_exists('admin_guard_redirect_back')) {
        function admin_guard_redirect_back(string $fallback = '/admin/index.php'): void
        {
            admin_redirect_back($fallback);
        }
    }

    if (!function_exists('admin_guard_forbidden_json')) {
        function admin_guard_forbidden_json(string $message = 'Forbidden'): void
        {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=UTF-8');
            }

            http_response_code(403);
            echo json_encode([
                'ok' => false,
                'message' => $message,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    if (!function_exists('admin_guard_debug_snapshot')) {
        function admin_guard_debug_snapshot(): array
        {
            return [
                'logged_in'    => function_exists('admin_is_logged_in') ? admin_is_logged_in() : false,
                'enabled'      => function_exists('admin_is_enabled') ? admin_is_enabled() : false,
                'user_id'      => function_exists('admin_current_user_id') ? admin_current_user_id() : 0,
                'role'         => function_exists('admin_current_role') ? admin_current_role() : '',
                'permissions'  => function_exists('admin_permissions') ? admin_permissions() : [],
                'script'       => function_exists('admin_current_script') ? admin_current_script() : basename((string)($_SERVER['SCRIPT_NAME'] ?? '')),
                'method'       => function_exists('admin_request_method') ? admin_request_method() : strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            ];
        }
    }
}

/**
 * default:
 * ถ้า require _guard.php เฉย ๆ = require login ทันที
 * ถ้าจะคุมเอง ให้ define ADMIN_GUARD_AUTO_RUN = false ก่อน require
 */
if (!defined('ADMIN_GUARD_AUTO_RUN') || ADMIN_GUARD_AUTO_RUN !== false) {
    admin_guard_boot();
}