<?php
/**
 * Minimal .env loader. Reads KEY=VALUE pairs from the project's .env file
 * into getenv()/$_ENV so config files never hold secrets in source.
 */
if (!function_exists('load_env')) {
    function load_env(string $path): void {
        static $loaded = false;
        if ($loaded || !is_file($path)) return;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");
            if ($key !== '' && !array_key_exists($key, $_ENV)) {
                @putenv("$key=$value");
                $_ENV[$key] = $value;
            }
        }
        $loaded = true;
    }
}

if (!function_exists('env')) {
    /**
     * Reads a config value loaded by load_env(). Prefers $_ENV over getenv()
     * because putenv() is disabled on some shared hosts (e.g. InfinityFree),
     * which leaves getenv() blind to values load_env() already read.
     */
    function env(string $key, ?string $default = null): ?string {
        if (array_key_exists($key, $_ENV)) return $_ENV[$key];
        $value = getenv($key);
        return $value === false ? $default : $value;
    }
}

// app.env has no leading dot so it shows up normally in web-based file
// managers that hide dotfiles — tried first so production (InfinityFree)
// can use it; .env stays the fallback for local dev (XAMPP).
load_env(__DIR__ . '/../app.env');
load_env(__DIR__ . '/../.env');
