<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Exact-path router. Every route needs a signed-in user unless it says 'auth' => false.
 * Options: auth (bool), roles (list of roles allowed), csrf (bool, on by default for POST), guard (bool: the entrance guard may open it).
 */
final class Router
{
    private array $routes = [];

    public function get(string $path, array $handler, array $opts = []): void
    {
        $this->routes['GET'][$path] = [$handler, $opts + ['auth' => true, 'roles' => null, 'csrf' => false, 'portal' => false, 'guard' => false]];
    }

    public function post(string $path, array $handler, array $opts = []): void
    {
        $this->routes['POST'][$path] = [$handler, $opts + ['auth' => true, 'roles' => null, 'csrf' => true, 'portal' => false, 'guard' => false]];
    }

    public function dispatch(string $method, string $path): void
    {
        $method = $method === 'HEAD' ? 'GET' : $method;
        $path = '/' . trim($path, '/');
        $route = $this->routes[$method][$path] ?? null;
        if ($route === null) {
            $this->fail(404);
        }
        [$handler, $o] = $route;
        if ($o['csrf'] && !Csrf::valid()) {
            $this->fail(419);
        }
        if ($o['portal']) {                                 // employee portal: signed in as an employee, not as staff
            if (!EmployeeAuth::check()) {
                redirect('me/login');
            }
            if (EmployeeAuth::mustChangePin() && !in_array($path, ['/me/pin', '/me/logout'], true)) {      // first sign-in with a PIN sent in a message
                redirect('me/pin');
            }
        } elseif ($o['auth']) {
            if (!Auth::check()) {
                $next = $method === 'GET' ? '?next=' . rawurlencode($path . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING'])) : '';
                redirect('login' . $next);
            }
            if (Auth::is('guard') && !$o['guard']) {            // the guard only ever sees the entrance page
                if ($method === 'GET' && !str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                    redirect('gate');
                }
                $this->fail(403);
            }
            if ($o['roles'] !== null && !Auth::is(...$o['roles'])) {
                $this->fail(403);
            }
        }
        [$class, $fn] = $handler;
        $class::$fn();
    }

    private function fail(int $code): never
    {
        http_response_code($code);
        $key = [403 => 'error.403', 404 => 'error.404', 419 => 'error.419'][$code] ?? 'error.404';
        if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            json_out(['ok' => false, 'error' => t($key)], $code);
        }
        View::render('error', ['code' => $code, 'message' => t($key), 'title' => (string) $code], Auth::check() ? 'layout' : 'layout_plain');
        exit;
    }
}
