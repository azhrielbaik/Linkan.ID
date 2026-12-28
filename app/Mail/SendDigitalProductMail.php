<?php

namespace App\Mail;

use App\Helpers\ReviewTokenHelper;
use App\Models\DigitalProduct;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SendDigitalProductMail extends Mailable
{
    use Queueable, SerializesModels;

    public $product;

    public $buyerName;

    public $transaction;

    public $reviewUrl;

    public $disputeUrl;

    public $downloadLink;

    public ?string $baseUrl;

    public function __construct(DigitalProduct $product, $buyerName, $transaction = null, ?string $baseUrl = null)
    {
        $this->product = $product;
        $this->buyerName = $buyerName;
        $this->transaction = $transaction;
        $this->baseUrl = self::normalizeBaseUrl($baseUrl);
        $this->downloadLink = $this->resolveDownloadLink($product, $this->baseUrl);

        if ($transaction && ! empty($transaction->order_id)) {
            $token = ReviewTokenHelper::generate($transaction->order_id);
            $this->reviewUrl = self::buildPublicUrl('/id/review/'.$token, $this->baseUrl);
            $this->disputeUrl = self::buildPublicUrl('/id/bantuan/sengketa', $this->baseUrl);
        }
    }

    public function build()
    {
        $orderId = $this->transaction ? $this->transaction->order_id : time();

        return $this->subject('Pesanan Produk Digital Anda: '.$this->product->title.' [#'.$orderId.']')
            ->view('emails.send-digital-product')
            ->with([
                'product' => $this->product,
                'buyerName' => $this->buyerName,
                'transaction' => $this->transaction,
                'downloadLink' => $this->downloadLink,
                'reviewUrl' => $this->reviewUrl,
                'disputeUrl' => $this->disputeUrl,
            ]);
    }

    /**
     * Validate and normalize an HTTP(S) origin (scheme + host + optional port).
     */
    public static function normalizeBaseUrl(?string $rawUrl): ?string
    {
        $rawUrl = trim((string) $rawUrl);
        if ($rawUrl === '') {
            return null;
        }

        $parts = parse_url($rawUrl);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '');
        if ($path !== '' && $path !== '/') {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $scheme.'://'.$host.$port;
    }

    public static function buildPublicUrl(string $path, ?string $baseUrl = null): string
    {
        $normalizedPath = '/'.ltrim($path, '/');
        $origin = self::normalizeBaseUrl($baseUrl);

        return $origin !== null ? $origin.$normalizedPath : url($normalizedPath);
    }

    public static function buildStorageFileUrl(string $filePath, ?string $baseUrl = null): string
    {
        $cleanPath = ltrim(trim($filePath), '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, strlen('storage/'));
        }

        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $cleanPath)));
        $origin = self::normalizeBaseUrl($baseUrl);

        return $origin !== null
            ? $origin.'/storage/'.$encodedPath
            : asset('storage/'.$encodedPath);
    }

    private function resolveDownloadLink(DigitalProduct $product, ?string $baseUrl): string
    {
        $isUpload = ($product->deliverable_type === 'upload' || $product->platform_type === 'upload');
        if ($isUpload) {
            $filePath = (string) ($product->deliverable_url ?: $product->platform_file);

            return $filePath !== '' ? self::buildStorageFileUrl($filePath, $baseUrl) : '';
        }

        $url = trim((string) ($product->deliverable_url ?: $product->platform_url));
        if ($url !== '' && ! preg_match('~^(?:f|ht)tps?://~i', $url)) {
            $url = 'https://'.$url;
        }

        return $url;
    }
}
