<?php

/**
 * Load Composer's autoloader, both when Zamu is developed on its own
 * (vendor/ next to public/) and when it is installed in an app
 * (vendor/wepesi/zamu/public, so the autoloader is three levels up).
 */

foreach ([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        return require $autoload;
    }
}

http_response_code(500);
header('Content-Type: text/plain; charset=UTF-8');
echo "Zamu: Composer's autoloader was not found. Run `composer install` first.\n";
exit(1);
