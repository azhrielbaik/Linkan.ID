<?php

namespace Tests\Feature;

use App\Jobs\SendDigitalProductEmailJob;
use App\Mail\SendDigitalProductMail;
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

    public function test_mail_uses_cloudflare_tunnel_origin_for_download_review_and_dispute_links(): void
    {
        $uploadProduct = DigitalProduct::withoutEvents(function () {
            return DigitalProduct::create([
                'user_id' => $this->product->user_id,
                'title' => 'Panduan Desain',
                'price' => 75000,
                'description' => 'E-book PDF lengkap',
                'platform_type' => 'upload',
                'platform_file' => 'digital_products/panduan desain.pdf',
                'deliverable_type' => 'upload',
                'deliverable_url' => 'digital_products/panduan desain.pdf',
                'button_text' => 'buy_now',
            ]);
        });

        $origin = 'https://random-tunnel-123.trycloudflare.com/';
        $mail = new SendDigitalProductMail($uploadProduct, 'Budi', $this->transaction, $origin);

        $this->assertSame(
            'https://random-tunnel-123.trycloudflare.com/storage/digital_products/panduan%20desain.pdf',
            $mail->downloadLink
        );
        $this->assertStringStartsWith(
            'https://random-tunnel-123.trycloudflare.com/id/review/',
            $mail->reviewUrl
        );
        $this->assertSame(
            'https://random-tunnel-123.trycloudflare.com/id/bantuan/sengketa',
            $mail->disputeUrl
        );

        $html = $mail->render();
        $this->assertStringContainsString('https://random-tunnel-123.trycloudflare.com/storage/digital_products/panduan%20desain.pdf', $html);
        $this->assertStringNotContainsString('http://linkan.gov/storage/', $html);
    }

    public function test_normalize_base_url_rejects_unsafe_or_malformed_origins(): void
    {
        $this->assertNull(SendDigitalProductMail::normalizeBaseUrl('javascript:alert(1)'));
        $this->assertNull(SendDigitalProductMail::normalizeBaseUrl('https://evil.test/steal'));
        $this->assertNull(SendDigitalProductMail::normalizeBaseUrl('https://user:pass@evil.test'));
        $this->assertNull(SendDigitalProductMail::normalizeBaseUrl('https://evil.test?a=1'));
        $this->assertSame(
            'https://abc-xyz.trycloudflare.com',
            SendDigitalProductMail::normalizeBaseUrl('https://abc-xyz.trycloudflare.com/')
        );
    }

    public function test_job_passes_origin_to_mailable(): void
    {
        Mail::fake();

        $origin = 'https://checkout-demo.trycloudflare.com';
        $job = new SendDigitalProductEmailJob($this->product, $this->transaction, $origin);
        $job->handle();

        Mail::assertSent(SendDigitalProductMail::class, function (SendDigitalProductMail $mail) use ($origin) {
            return $mail->baseUrl === $origin
                && $mail->disputeUrl === $origin.'/id/bantuan/sengketa';
        });
    }
}
