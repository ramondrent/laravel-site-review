<?php

namespace RamonDrent\SiteReview\Console\Concerns;

trait EditsEnvFile
{
    protected function setEnvValue(string $key, string $value, ?string $legacyKey = null, bool $quote = false): bool
    {
        $path = $this->laravel->environmentFilePath();
        if (! is_file($path) || ! is_writable($path)) {
            $this->error('The application .env file must exist and be writable.');

            return false;
        }

        $formatted = $quote ? "'".$value."'" : $value;
        $line = $key.'='.$formatted;
        $content = (string) file_get_contents($path);
        $pattern = '/^'.preg_quote($key, '/').'=.*$/m';

        if (preg_match($pattern, $content)) {
            $content = (string) preg_replace_callback($pattern, fn () => $line, $content);
        } elseif ($legacyKey !== null && preg_match('/^'.preg_quote($legacyKey, '/').'=.*$/m', $content)) {
            $legacyPattern = '/^'.preg_quote($legacyKey, '/').'=.*$/m';
            $content = (string) preg_replace_callback($legacyPattern, fn () => $line, $content);
        } else {
            $content = rtrim($content).PHP_EOL.$line.PHP_EOL;
        }

        if (file_put_contents($path, $content, LOCK_EX) === false) {
            $this->error("Could not write {$key} to .env.");

            return false;
        }

        return true;
    }

    protected function envHasKey(string $key): bool
    {
        $path = $this->laravel->environmentFilePath();
        if (! is_file($path) || ! is_readable($path)) {
            return false;
        }

        $content = (string) file_get_contents($path);

        return (bool) preg_match('/^'.preg_quote($key, '/').'=.+$/m', $content);
    }
}
