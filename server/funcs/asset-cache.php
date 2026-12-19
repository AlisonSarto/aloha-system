<?php

function asset_version(string $url): ?string
{
    $path = parse_url($url, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return null;
    }
    if ($path[0] !== '/') {
        $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = rtrim(dirname($requestPath), '/') . '/' . $path;
    }
    $path = '/' . ltrim(preg_replace('#/\.(?:/|$)#', '/', $path) ?? $path, '/');

    $file = realpath($_SERVER['DOCUMENT_ROOT'] . $path);
    $root = realpath($_SERVER['DOCUMENT_ROOT']);
    if ($file === false || $root === false || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) {
        return null;
    }

    $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (!in_array($extension, ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'bmp', 'tif', 'tiff', 'svg', 'ico'], true)) {
        return null;
    }

    return hash_file('sha256', $file) ?: null;
}

function version_asset_urls(string $html): string
{
    foreach (headers_list() as $header) {
        if (stripos($header, 'Content-Type:') === 0 && stripos($header, 'Content-Type: text/html') !== 0) {
            return $html;
        }
    }

    return preg_replace_callback(
        '/\b(src|href)=((["\'])([^"\']+)\3)/i',
        static function (array $match): string {
            $url = $match[4];
            if (preg_match('/^(?:[a-z][a-z0-9+.-]*:|\/\/|#|data:)/i', $url)) {
                return $match[0];
            }
            $version = asset_version($url);
            if ($version === null) {
                return $match[0];
            }

            $parts = parse_url($url);
            $queryItems = isset($parts['query']) ? explode('&', $parts['query']) : [];
            $queryItems = array_values(array_filter($queryItems, static fn (string $item): bool => !preg_match('/^v(?:=|$)/', $item)));
            $query = $queryItems === [] ? '' : implode('&', $queryItems) . '&';
            $fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
            $path = $parts['path'] ?? $url;
            $updated = $path . '?' . $query . 'v=' . $version . $fragment;
            return $match[1] . '=' . $match[3] . $updated . $match[3];
        },
        $html
    ) ?? $html;
}

ob_start('version_asset_urls');
