<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

$worker = (int) $argv[1];
$database = config('database.connections.sqlite.database');
$connection = DB::connection();
$connection->statement('PRAGMA busy_timeout = 10000');

// Hold both credential-validated requests immediately before the claim write.
$connection->beforeExecuting(function (string $sql) use ($database, $worker) {
    if (! str_starts_with($sql, 'update') || ! str_contains($sql, 'active_session_hash')) {
        return;
    }

    touch($database.'.'.$worker);
    $otherWorker = $database.'.'.(3 - $worker);
    $deadline = microtime(true) + 10;

    while (! is_file($otherWorker)) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('The other worker did not reach the login claim.');
        }
        usleep(10_000);
        clearstatcache();
    }
});

$request = Request::create('http://localhost/login', 'POST', [
    'email' => 'concurrent@biringancity.gov.ph',
    'password' => 'password',
]);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);

if ($response->getStatusCode() !== 302) {
    fwrite(STDERR, 'Login returned HTTP '.$response->getStatusCode().PHP_EOL);
    exit(1);
}

echo parse_url($response->headers->get('Location'), PHP_URL_PATH);
