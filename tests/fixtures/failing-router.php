<?php

/**
 * Router for ServerErrorTest: the API runs on a database whose reads fail
 * with a PHP Error (not an Exception), to check that the API still answers
 * with its JSON error.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$database = new class (\Wepesi\Zamu\Config::databasePath([])) extends \Wepesi\Zamu\Database {
    public function getTraces($limit = 100, $offset = 0, $filters = [])
    {
        throw new \TypeError('Storage failed');
    }
};

\Wepesi\Zamu\Server::handle($database);
return true;
