<?php

namespace Tests\Feature;

use App\Jobs\SendDigitalProductEmailJob;
use App\Models\DigitalProduct;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class SendDigitalProductEmailJobTest extends TestCase
{
    use RefreshDatabase;

    private DigitalProduct $product;

    private Transaction $transaction;

    protected function setUp(): void
    {
        parent::setUp();

        $seller = User::factory()->create([
            'role' => 'admin_seller',
        ]);

        $this->product = DigitalProduct::withoutEvents(function () use ($seller) {
            return DigitalProduct::create([
                'user_id' => $seller->id,
                'title' => 'Produk Digital Test',
                'price' => 50000,
                'description' => 'Deskripsi produk',
                'platform_type' => 'other',
                'platform_url' => 'https://example.com/file',
                'button_text' => 'buy_now',
            ]);
        });

        $this->transaction = Transaction::withoutEvents(function () {
            return Transaction::create([
                'order_id' => 'ORDER-JOB-TEST',
                'product_id' => $this->product->id,
                'buyer_name' => 'Pembeli Test',
                'buyer_email' => 'buyer@example.com',
                'qty' => 1,
                'total_price' => 50000,
                'status' => 'success',
            ]);
        });
    }

    public function test_smtp_timeout_is_bounded_below_job_and_worker_timeout(): void
    {
        $job = new SendDigitalProductEmailJob($this->product, $this->transaction);
        $smtpTimeout = config('mail.mailers.smtp.timeout');

        $this->assertNotNull($smtpTimeout);
        $this->assertGreaterThan(0, $smtpTimeout);
        $this->assertLessThan($job->timeout, $smtpTimeout);
        $this->assertLessThan(60, $job->timeout);
        $this->assertSame(3, $job->tries);
    }

    public function test_job_releases_for_retry_when_smtp_fails_before_max_tries(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection timed out'));

        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('attempts')->andReturn(1);
        $queueJob->shouldReceive('isDeleted')->andReturn(false);
        $queueJob->shouldReceive('isReleased')->andReturn(false);
        $queueJob->shouldReceive('isDeletedOrReleased')->andReturn(false);
        $queueJob->shouldReceive('release')->once()->with(60);

        $job = new SendDigitalProductEmailJob($this->product, $this->transaction);
        $job->setJob($queueJob);
        $job->handle();
    }

    public function test_job_fails_cleanly_at_max_tries_without_throwing(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection timed out'));

        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('attempts')->andReturn(3);
        $queueJob->shouldReceive('isDeleted')->andReturn(false);
        $queueJob->shouldReceive('isReleased')->andReturn(false);
        $queueJob->shouldReceive('isDeletedOrReleased')->andReturn(false);
        $queueJob->shouldReceive('fail')->once()->with(Mockery::type(\RuntimeException::class));

        $job = new SendDigitalProductEmailJob($this->product, $this->transaction);
        $job->setJob($queueJob);
        $job->handle();
    }
}

