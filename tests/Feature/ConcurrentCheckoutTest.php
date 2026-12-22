<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real concurrency: two separate PHP processes check out the last item at the
 * same moment. Needs a database with row locks (MySQL), so it is skipped on the
 * default in-memory SQLite run and executed by the MySQL job in CI.
 */
class ConcurrentCheckoutTest extends TestCase
{
    private ?Product $product = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs MySQL row locking (run with DB_CONNECTION=mysql).');
        }

        // Workers use their own connections, so data must be really committed:
        // no RefreshDatabase transaction here.
        $this->artisan('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        if ($this->product) {
            $orderIds = OrderItem::where('product_id', $this->product->id)->pluck('order_id');
            OrderItem::whereIn('order_id', $orderIds)->delete();
            Order::whereIn('id', $orderIds)->delete();
            $this->product->delete();
        }

        parent::tearDown();
    }

    private function startWorker(string $handle, float $startAt, string $email): Process
    {
        $process = new Process(
            [PHP_BINARY, base_path('tests/Support/checkout-worker.php'), $handle, 'M', (string) $startAt, $email],
            base_path(),
            [
                'APP_ENV' => 'testing',
                'SESSION_DRIVER' => 'file',
                'CACHE_STORE' => 'array',
                'QUEUE_CONNECTION' => 'sync',
                'MAIL_MAILER' => 'array',
            ],
        );
        $process->setTimeout(60);
        $process->start();

        return $process;
    }

    public function test_two_simultaneous_checkouts_for_the_last_item_cannot_oversell(): void
    {
        $this->product = Product::factory()->create([
            'handle' => 'race-'.Str::lower(Str::random(8)),
            'stock' => 1,
            'sizes' => ['M'],
        ]);
        $this->product->replaceSizeStocks(['M' => 1]); // the last unit of the size

        $startAt = microtime(true) + 3.0; // lets both workers boot and fill their carts first
        $workers = [
            $this->startWorker($this->product->handle, $startAt, 'a@example.com'),
            $this->startWorker($this->product->handle, $startAt, 'b@example.com'),
        ];

        $results = [];
        foreach ($workers as $worker) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), "Worker failed:\n".$worker->getErrorOutput().$worker->getOutput());
            $results[] = json_decode(trim($worker->getOutput()), true);
        }

        $placed = array_values(array_filter($results, fn ($r) => str_contains((string) $r['location'], '/order/')));
        $rejected = array_values(array_filter($results, fn ($r) => ! str_contains((string) $r['location'], '/order/')));

        $this->assertCount(1, $placed, 'Exactly one checkout should succeed: '.json_encode($results));
        $this->assertCount(1, $rejected);
        $this->assertSame(302, $rejected[0]['status']);
        $this->assertNotEmpty($rejected[0]['error'], 'The losing checkout should be told why.');

        $this->assertSame(0, $this->product->fresh()->stock, 'Stock must not go negative.');
        $this->assertSame(0, $this->product->fresh()->stockFor('M'));
        $this->assertSame(1, OrderItem::where('product_id', $this->product->id)->count());
        $this->assertSame(1, (int) OrderItem::where('product_id', $this->product->id)->sum('quantity'));
    }
}
