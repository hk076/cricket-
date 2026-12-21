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
    public static function view(string $view, array $data = [], ?string $layout = 'layouts/main', int $statusCode = 200): self
    {
        $viewFile = APP_PATH . '/Views/' . ltrim($view, '/') . '.php';
        if (!is_file($viewFile)) {
            return new self('View not found.', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        // Prevent path traversal out of Views directory
        $realViews = realpath(APP_PATH . '/Views');
        $realTarget = realpath($viewFile);
        if ($realViews === false || $realTarget === false || !str_starts_with($realTarget, $realViews . DIRECTORY_SEPARATOR)) {
            return new self('Forbidden view path.', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        extract($data, EXTR_SKIP);
        ob_start();
        require $realTarget;
        $content = (string) ob_get_clean();

        if ($layout !== null) {
            $layoutFile = APP_PATH . '/Views/' . ltrim($layout, '/') . '.php';
            $realLayout = realpath($layoutFile);
            if ($realLayout !== false && str_starts_with($realLayout, $realViews . DIRECTORY_SEPARATOR)) {
                ob_start();
                require $realLayout;
                $content = (string) ob_get_clean();
            }
        }

        return new self(
            content: $content,
            statusCode: $statusCode,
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
