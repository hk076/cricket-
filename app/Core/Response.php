<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private readonly string $content,
        private readonly int $statusCode = 200,
        private readonly array $headers = [],
    ) {}

    /**
     * Standard API v1 JSON envelope.
     *
     * @param array<string, mixed> $errors
     * @param array<string, mixed> $meta
     */
    public static function json(
        bool $success,
        string $message,
        mixed $data = null,
        array $errors = [],
        int $statusCode = 200,
        array $meta = [],
    ): self {
        $payload = [
            'success' => $success,
            'message' => $message,
            'data'    => $data,
            'errors'  => (object) $errors,
            'meta'    => (object) array_merge([
                'timestamp_utc' => utc_now(),
                'api_version'   => 'v1',
            ], $meta),
        ];

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new self(
            content: $json,
            statusCode: $statusCode,
            headers: [
                'Content-Type'  => 'application/json; charset=UTF-8',
                'Cache-Control' => 'no-store',
            ],
        );
    }

    /**
     * Render a PHP view template inside an optional layout using safe output escaping.
     *
     * @param array<string, mixed> $data
     */
    public static function view(string $__viewName, array $__viewData = [], ?string $__viewLayout = 'layouts/main', int $__viewStatus = 200): self
    {
        $__viewFile = APP_PATH . '/Views/' . ltrim($__viewName, '/') . '.php';
        if (!is_file($__viewFile)) {
            return new self('View not found.', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        // Prevent path traversal out of Views directory
        $__realViews = realpath(APP_PATH . '/Views');
        $__realTarget = realpath($__viewFile);
        if ($__realViews === false || $__realTarget === false || !str_starts_with($__realTarget, $__realViews . DIRECTORY_SEPARATOR)) {
            return new self('Forbidden view path.', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        extract($__viewData, EXTR_SKIP);
        ob_start();
        require $__realTarget;
        $content = (string) ob_get_clean();

        if ($__viewLayout !== null) {
            $__layoutFile = APP_PATH . '/Views/' . ltrim($__viewLayout, '/') . '.php';
            $__realLayout = realpath($__layoutFile);
            if ($__realLayout !== false && str_starts_with($__realLayout, $__realViews . DIRECTORY_SEPARATOR)) {
                ob_start();
                require $__realLayout;
                $content = (string) ob_get_clean();
            }
        }

        return new self(
            content: $content,
            statusCode: $__viewStatus,
            headers: ['Content-Type' => 'text/html; charset=UTF-8'],
        );
    }

    public static function redirect(string $url, int $statusCode = 302): self
    {
        return new self('', $statusCode, ['Location' => $url]);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    public function content(): string
    {
        return $this->content;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function send(): void
    {
        http_response_code($this->statusCode);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->content;
    }
}
