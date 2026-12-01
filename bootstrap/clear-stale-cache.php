<?php

/*
 * Hosting without a terminal (Plesk file manager): after new code is uploaded or .env is edited, an older
 * `config:cache` / `route:cache` file would keep serving the old settings and routes (new pages 404, new .env values
 * ignored). Before Laravel loads them, any cache file older than what it was built from is deleted, so the app reads
 * the new files directly. A cache built after the last change is kept. Costs a few file-date checks per request.
 */

(static function (): void {
    $root = dirname(__DIR__);
    $newest = static function (array $patterns): int {
        $time = 0;
        foreach ($patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                $time = max($time, (int) @filemtime($file));
            }
        }

        return $time;
    };

    $sources = [
        'config.php' => ["$root/.env", "$root/config/*.php"],
        'routes-v7.php' => ["$root/routes/*.php", "$root/app/Http/Controllers/*.php", "$root/app/Http/Controllers/*/*.php"],
        'events.php' => ["$root/app/Listeners/*.php", "$root/app/Providers/*.php"],
        'packages.php' => ["$root/composer.lock"],
        'services.php' => ["$root/composer.lock"],
    ];
    foreach ($sources as $file => $patterns) {
        $path = __DIR__."/cache/$file";
        if (is_file($path) && (int) @filemtime($path) < $newest($patterns)) {
            @unlink($path);
        }
    }
})();
