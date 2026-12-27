<?php

namespace Uploady\Tests\Support;

use CurlHandle;
use CURLStringFile;
use RuntimeException;

/**
 * A visitor with its own cookies
 */
final class Browser
{
    private CurlHandle $curl;

    public function __construct(private string $url)
    {
        $this->curl = curl_init();

        curl_setopt_array($this->curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEFILE => '',
            CURLOPT_TIMEOUT => 60,
        ]);
    }

    public function get(string $path, array $headers = []): Response
    {
        curl_setopt($this->curl, CURLOPT_HTTPGET, true);

        return $this->send($path, $headers);
    }

    public function head(string $path): Response
    {
        curl_setopt($this->curl, CURLOPT_NOBODY, true);
        $response = $this->send($path);
        curl_setopt($this->curl, CURLOPT_NOBODY, false);

        return $response;
    }

    public function post(string $path, array $fields = [], array $headers = []): Response
    {
        $hasFile = array_filter($fields, fn($field) => $field instanceof CURLStringFile);

        curl_setopt($this->curl, CURLOPT_POST, true);
        curl_setopt($this->curl, CURLOPT_POSTFIELDS, $hasFile ? $fields : http_build_query($fields));

        return $this->send($path, $headers);
    }

    /**
     * Send a form with the CSRF token of a page
     */
    public function submit(string $path, array $fields = [], string $page = 'login.php'): Response
    {
        return $this->post($path, ['csrf' => $this->token($page)] + $fields);
    }

    /**
     * Get the CSRF token from a page
     */
    public function token(string $page = 'index.php'): string
    {
        if (!preg_match('/value="([0-9a-f]{64})" name="csrf"/', $this->get($page)->body, $matches)) {
            throw new RuntimeException("{$page} has no CSRF token");
        }

        return $matches[1];
    }

    public function login(string $username, string $password = App::PASSWORD): Response
    {
        return $this->submit('login.php', ['username' => $username, 'password' => $password]);
    }

    public function setCookie(string $name, string $value): void
    {
        curl_setopt($this->curl, CURLOPT_COOKIELIST, "Set-Cookie: {$name}={$value}; domain=127.0.0.1; path=/");
    }

    /**
     * Open a page and return the lines of its headers
     */
    public function headers(string $path, array $headers = []): array
    {
        curl_setopt($this->curl, CURLOPT_HEADER, true);
        curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        $response = $this->send($path, $headers);
        curl_setopt($this->curl, CURLOPT_HEADER, false);

        return explode("\r\n", strstr($response->body, "\r\n\r\n", true));
    }

    public function cookie(string $name): ?string
    {
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) as $line) {
            $cookie = explode("	", $line);

            if ($cookie[5] === $name) {
                return $cookie[6];
            }
        }

        return null;
    }

    /**
     * Upload a file with the upload form
     */
    public function upload(string $name = 'file.txt', string $content = 'content', string $type = 'text/plain'): Response
    {
        // The page redirects to the login if uploads need an account
        preg_match('/value="([0-9a-f]{64})" name="csrf"/', $this->get('index.php')->body, $token);

        return $this->post('actions/upload_file.php', [
            'csrf' => $token[1] ?? '',
            'file' => new CURLStringFile($content, $name, $type),
        ]);
    }

    private function send(string $path, array $headers = []): Response
    {
        curl_setopt($this->curl, CURLOPT_URL, str_starts_with($path, 'http') ? $path : "{$this->url}/{$path}");
        curl_setopt($this->curl, CURLOPT_HTTPHEADER, $headers);

        $body = curl_exec($this->curl);

        if ($body === false) {
            throw new RuntimeException("{$path}: " . curl_error($this->curl));
        }

        $location = (string) curl_getinfo($this->curl, CURLINFO_REDIRECT_URL);

        return new Response(
            curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE),
            ltrim(substr($location, strlen($this->url)), '/'),
            $body
        );
    }
}
