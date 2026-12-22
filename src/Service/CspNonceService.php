<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Generates and stores a per-request cryptographically secure CSP nonce.
 *
 * Stored on the main Request attributes (with ResetInterface fallback) so
 * nonces never leak across requests in FrankenPHP worker mode.
 */
final class CspNonceService implements ResetInterface
{
    private const string REQUEST_ATTRIBUTE = '_csp_nonce';

    private ?string $fallbackNonce = null;

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {}

    public function getNonce(): string
    {
        $request = $this->requestStack->getMainRequest();
        if ($request !== null) {
            $nonce = $request->attributes->get(self::REQUEST_ATTRIBUTE);
            if (!\is_string($nonce) || $nonce === '') {
                $nonce = $this->generateNonce();
                $request->attributes->set(self::REQUEST_ATTRIBUTE, $nonce);
            }

            return $nonce;
        }

        return $this->fallbackNonce ??= $this->generateNonce();
    }

    public function reset(): void
    {
        $this->fallbackNonce = null;
    }

    private function generateNonce(): string
    {
        return base64_encode(random_bytes(16));
    }
}
