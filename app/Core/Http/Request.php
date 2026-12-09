<?php
/**
 * ------------------------------------------------------------------
 *  Papastro Framework v5.0.0
 *  Hybrid PHP + Astro-style Modular Monolith Framework
 *
 *  @author     kangpcode (Dhafa Nazula Permadi)
 *  @copyright  Copyright (c) kangpcode
 *  @license    Free to use & modify, watermark must remain in source
 * ------------------------------------------------------------------
 */

declare(strict_types=1);

namespace Papastro\Http;

use Closure;

/**
 * Represents an incoming HTTP request.
 */
class Request
{
    /**
     * The request method.
     */
    protected string $method;

    /**
     * The request URI path.
     */
    protected string $path;

    /**
     * Query string parameters.
     */
    protected array $query;

    /**
     * POST data / request body.
     */
    protected array $data;

    /**
     * Server variables.
     */
    protected array $server;

    /**
     * Uploaded files.
     */
    protected array $files;

    /**
     * Cookies.
     */
    protected array $cookies;

    /**
     * Request headers.
     */
    protected array $headers;

    /**
     * The route resolver callback.
     */
    protected ?Closure $routeResolver = null;

    /**
     * Raw request body (set by the runtime server or lazily read from php://input).
     */
    protected ?string $rawBody = null;

    /**
     * Trusted proxy IPs (or '*') for X-Forwarded-* headers.
     */
    protected static array $trustedProxies = [];

    public static function setTrustedProxies(array $proxies): void
    {
        static::$trustedProxies = $proxies;
    }

    public function setRawBody(string $body): static
    {
        $this->rawBody = $body;
        return $this;
    }

    public function rawBody(): string
    {
        return $this->rawBody ??= (string) @file_get_contents('php://input');
    }

    /**
     * Create a new Request instance.
     */
    public function __construct(
        string $method,
        string $path,
        array  $query   = [],
        array  $data    = [],
        array  $server  = [],
        array  $files   = [],
        array  $cookies = [],
        array  $headers = []
    ) {
        $this->method  = strtoupper($method);
        $this->path    = $path;
        $this->query   = $query;
        $this->data    = $data;
        $this->server  = $server;
        $this->files   = $files;
        $this->cookies = $cookies;
        $this->headers = $headers;
    }

    /**
     * Create a new Request instance for the given URI and parameters.
     */
    public static function create(
        string $uri = '/',
        string $method = 'GET',
        array $parameters = [],
        array $cookies = [],
        array $files = [],
        array $server = [],
        ?string $content = null
    ): static {
        $parsed = parse_url($uri);
        $path = $parsed['path'] ?? '/';
        $queryString = $parsed['query'] ?? '';
        parse_str($queryString, $queryParams);

        $isPost = in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $query = $isPost ? $queryParams : array_merge($queryParams, $parameters);
        $data = $isPost ? $parameters : [];

        $headers = static::extractHeaders($server);

        $request = new static(
            $method,
            $path,
            $query,
            $data,
            $server,
            $files,
            $cookies,
            $headers
        );

        if ($content !== null) {
            $request->setRawBody($content);
        }

        return $request;
    }

    /**
     * Create a new request from the PHP superglobals.
     */
    public static function capture(): static
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        // Support method overriding via X-HTTP-Method-Override or _method field
        if ($method === 'POST') {
            $override = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']
                ?? $_POST['_method']
                ?? null;
            if (is_string($override) && in_array(strtoupper($override), ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = strtoupper($override);
            }
        }

        $uri     = $_SERVER['REQUEST_URI'] ?? '/';
        $path    = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path    = static::normalizePath($path, $_SERVER);
        $headers = function_exists('getallheaders') ? getallheaders() : static::extractHeaders($_SERVER);

        return new static(
            $method,
            $path,
            $_GET,
            $_POST,
            $_SERVER,
            $_FILES,
            $_COOKIE,
            $headers
        );
    }

    /**
     * Normalize request path across cPanel/aaPanel subdirectories, root .htaccess rewrites,
     * and direct /index.php/ fallback URLs when mod_rewrite is unavailable.
     */
    public static function normalizePath(string $path, array $server = []): string
    {
        $path = rawurldecode($path);
        $scriptName = str_replace('\\', '/', (string) ($server['SCRIPT_NAME'] ?? ''));

        if ($scriptName !== '' && $scriptName !== '/') {
            $scriptDir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');

            // Strip full script directory if URL hits subdirectory or /public directly
            if ($scriptDir !== '' && ($path === $scriptDir || str_starts_with($path, $scriptDir . '/'))) {
                $path = substr($path, strlen($scriptDir)) ?: '/';
            } elseif (str_ends_with($scriptDir, '/public')) {
                // Handle cPanel root .htaccess rewriting /subapp/* -> /subapp/public/*
                $baseSubDir = rtrim(dirname($scriptDir), '/');
                if ($baseSubDir !== '' && $baseSubDir !== '/' && ($path === $baseSubDir || str_starts_with($path, $baseSubDir . '/'))) {
                    $path = substr($path, strlen($baseSubDir)) ?: '/';
                }
            }
        }

        // Strip /index.php prefix when mod_rewrite is unavailable on shared hosting
        if ($path === '/index.php') {
            $path = '/';
        } elseif (str_starts_with($path, '/index.php/')) {
            $path = substr($path, strlen('/index.php')) ?: '/';
        }

        return '/' . ltrim($path, '/');
    }

    /**
     * Extract headers from $_SERVER.
     */
    protected static function extractHeaders(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', substr($key, 5));
                $headers[$name] = $value;
            }
        }
        return $headers;
    }

    /**
     * Get the request method.
     */
    public function method(): string
    {
        return $this->method;
    }

    /**
     * Get the request path.
     */
    public function path(): string
    {
        return $this->path;
    }

    /**
     * Get the request path (alias for path()).
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Get the full URI.
     */
    public function uri(): string
    {
        return $this->server['REQUEST_URI'] ?? $this->path;
    }

    /**
     * Get a query parameter by key.
     */
    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /**
     * Get all query parameters.
     */
    public function allQuery(): array
    {
        return $this->query;
    }

    /**
     * Get input from POST data, then query string.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /**
     * Get all input data (POST + query string).
     */
    public function all(): array
    {
        $json = [];
        if (str_contains(strtolower((string) $this->header('Content-Type', '')), 'application/json')) {
            $json = $this->json() ?: [];
        }
        return array_merge($this->query, $json, $this->data);
    }

    /**
     * Get only the specified keys from input.
     */
    public function only(array $keys): array
    {
        return array_intersect_key($this->all(), array_flip($keys));
    }

    /**
     * Get all input except specified keys.
     */
    public function except(array $keys): array
    {
        return array_diff_key($this->all(), array_flip($keys));
    }

    /**
     * Replace input dataset (used by middleware).
     */
    public function replace(array $input): static
    {
        if ($this->method() === 'GET') {
            $this->query = $input;
        } else {
            $this->data = $input;
        }
        return $this;
    }

    /**
     * Sanitize input against XSS attacks.
     */
    public function sanitize(): static
    {
        $this->data  = \Papastro\Security\Security::sanitize($this->data);
        $this->query = \Papastro\Security\Security::sanitize($this->query);
        return $this;
    }

    /**
     * Get a specific header (case-insensitive, accepts "X-Foo", "x_foo", "HTTP_X_FOO").
     */
    public function header(string $key, mixed $default = null): mixed
    {
        $norm = static fn (string $k): string => strtolower(str_replace('_', '-', preg_replace('/^HTTP_/i', '', $k)));
        $needle = $norm($key);
        foreach ($this->headers as $name => $value) {
            if ($norm((string) $name) === $needle) {
                return $value;
            }
        }
        return $default;
    }

    /**
     * Get all headers.
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Get a server variable.
     */
    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    /**
     * Get a cookie value.
     */
    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    /**
     * Get an uploaded file.
     */
    public function file(string $key): mixed
    {
        return $this->files[$key] ?? null;
    }

    /**
     * Determine if the request is an AJAX request.
     */
    public function isAjax(): bool
    {
        return strtolower((string) $this->header('X-Requested-With', '')) === 'xmlhttprequest';
    }

    /**
     * Determine if the request expects JSON.
     */
    public function expectsJson(): bool
    {
        return $this->isAjax() || str_contains((string) $this->header('Accept', ''), 'application/json');
    }

    /**
     * Determine if the request wants JSON (alias for expectsJson()).
     */
    public function wantsJson(): bool
    {
        return $this->expectsJson();
    }

    /**
     * Determine if the request is sending JSON.
     */
    public function isJson(): bool
    {
        return str_contains((string) $this->header('Content-Type', ''), 'application/json');
    }

    /**
     * Determine if the request is a specific HTTP method.
     */
    public function isMethod(string $method): bool
    {
        return strtoupper($method) === $this->method;
    }

    /**
     * Check if input key exists.
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    /**
     * Check if all keys exist in input.
     */
    public function hasAll(array $keys): bool
    {
        foreach ($keys as $key) {
            if (!$this->has($key)) return false;
        }
        return true;
    }

    /**
     * Get the decoded JSON body.
     */
    public function json(?string $key = null, mixed $default = null): mixed
    {
        $decoded = json_decode($this->rawBody(), true);
        $decoded = is_array($decoded) ? $decoded : [];

        return $key === null ? $decoded : ($decoded[$key] ?? $default);
    }

    /**
     * Get the bearer token from the Authorization header.
     */
    public function bearerToken(): ?string
    {
        $header = $this->header('Authorization', '');
        if (str_starts_with($header, 'Bearer ')) {
            return substr($header, 7);
        }
        return null;
    }

    /**
     * Get the route parameters from the current route.
     */
    public function routeParameters(): array
    {
        $route = $this->route();
        return $route ? $route->getParameters() : [];
    }

    /**
     * Get the current route.
     */
    public function route(): mixed
    {
        return $this->routeResolver ? ($this->routeResolver)() : null;
    }

    /**
     * Set the route resolver.
     */
    public function setRouteResolver(Closure $resolver): void
    {
        $this->routeResolver = $resolver;
    }

    /**
     * Get the client IP address. X-Forwarded-For is honoured ONLY from trusted proxies
     * (configure via app.trusted_proxies) so clients cannot spoof their IP / bypass rate limits.
     */
    public function ip(): string
    {
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '127.0.0.1');

        $trusted = static::$trustedProxies;
        if ($trusted && (in_array('*', $trusted, true) || in_array($remote, $trusted, true))) {
            $forwarded = (string) $this->header('X-Forwarded-For', '');
            if ($forwarded !== '') {
                $candidate = trim(explode(',', $forwarded)[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    return $candidate;
                }
            }
        }

        return $remote;
    }

    /**
     * Determine if the request was made over HTTPS.
     */
    public function isSecure(): bool
    {
        if (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off') {
            return true;
        }
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '');
        $trusted = static::$trustedProxies;
        if ($trusted && (in_array('*', $trusted, true) || in_array($remote, $trusted, true))) {
            return strtolower((string) $this->header('X-Forwarded-Proto', '')) === 'https';
        }
        return false;
    }

    /**
     * Get the request host.
     */
    public function host(): string
    {
        return $this->server['HTTP_HOST'] ?? $this->server['SERVER_NAME'] ?? 'localhost';
    }

    /**
     * Get full URL.
     */
    public function url(): string
    {
        $scheme = $this->isSecure() ? 'https' : 'http';
        return "{$scheme}://{$this->host()}{$this->uri()}";
    }

    /**
     * Get full URL including query string.
     */
    public function fullUrl(): string
    {
        $url = $this->url();
        $query = $this->server['QUERY_STRING'] ?? '';
        return $query !== '' ? "{$url}?{$query}" : $url;
    }

    /**
     * Validate request data.
     */
    public function validate(array $rules): array
    {
        $validator = new \Papastro\Validation\Validator($this->all(), $rules);

        if ($validator->fails()) {
            throw new \Papastro\Validation\ValidationException($validator);
        }

        return $validator->validated();
    }
}
