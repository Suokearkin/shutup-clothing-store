<?php

/*
 * Child process for ConcurrentCheckoutTest: a separate PHP process (so it gets
 * its own database connection) that adds one item to a cart, waits until the
 * agreed start time, then checks out. Prints one JSON line describing the result.
 *
 * Usage: php checkout-worker.php <handle> <size> <startAt (unix float)> <email>
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

[, $handle, $size, $startAt, $email] = $argv;

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$send = function (Request $request) use ($kernel) {
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);

    return $response;
};

$cookiesOf = function ($response): array {
    $cookies = [];
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }

    return $cookies;
};

$add = $send(Request::create("/cart/add/{$handle}", 'POST', ['size' => $size, 'quantity' => 1]));
$cookies = $cookiesOf($add);

// Hold the row lock for a moment once it is taken. Without a working
// lockForUpdate() the other process reads the same stock meanwhile and
// both orders go through.
DB::listen(function ($query) {
    if (stripos($query->sql, 'for update') !== false) {
        usleep(400_000);
    }
});

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

$response = $send(Request::create('/checkout', 'POST', [
    'first_name' => 'Race', 'last_name' => 'Tester', 'customer_email' => $email,
    'address' => '1 Test Street', 'city' => 'Testville',
], $cookies));

echo json_encode([
    'status' => $response->getStatusCode(),
    'location' => $response->headers->get('Location'),
    'error' => $response->getSession()?->get('error'),
]), PHP_EOL;
