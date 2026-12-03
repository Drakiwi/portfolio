<?php
declare(strict_types=1);

function portfolio_data_directory(): string
{
    $configured = getenv('PORTFOLIO_DATA_DIR');
    if ($configured !== false && trim($configured) !== '') {
        return rtrim($configured, '/\\');
    }

    return __DIR__ . DIRECTORY_SEPARATOR . 'data';
}

function portfolio_data_file(string $name): string
{
    if (!in_array($name, ['admin.php', 'projects.php'], true)) {
        throw new InvalidArgumentException('Nom de fichier de données invalide.');
    }

    return portfolio_data_directory() . DIRECTORY_SEPARATOR . $name;
}

function portfolio_read_json(string $path, array $fallback = []): array
{
    if (!is_file($path)) {
        return $fallback;
    }

    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return $fallback;
    }

    flock($handle, LOCK_SH);
    $contents = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    if (!is_string($contents)) {
        return $fallback;
    }

    $separator = strpos($contents, "\n");
    if ($separator === false) {
        return $fallback;
    }

    $decoded = json_decode(substr($contents, $separator + 1), true);
    return is_array($decoded) ? $decoded : $fallback;
}

function portfolio_write_json(string $path, array $data): bool
{
    $directory = dirname($path);
    if (!is_dir($directory) && !@mkdir($directory, 0750, true) && !is_dir($directory)) {
        return false;
    }

    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (!is_string($json)) {
        return false;
    }

    $handle = @fopen($path, 'c+b');
    if ($handle === false) {
        return false;
    }

    $contents = "<?php http_response_code(404); exit; ?>\n" . $json;
    $written = false;
    if (flock($handle, LOCK_EX)) {
        $written = ftruncate($handle, 0) && rewind($handle) && fwrite($handle, $contents) === strlen($contents) && fflush($handle);
        flock($handle, LOCK_UN);
    }
    fclose($handle);

    return $written;
}