<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\CspNonceService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

readonly class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    private CspNonceService $cspNonceService;

    public function __construct(
        #[Autowire(env: 'MERCURE_PUBLIC_URL')]
        private string $mercurePublicUrl,
        #[Autowire(env: 'EMOJI_BASE_URL')]
        private string $emojiBaseUrl,
        ?CspNonceService $cspNonceService = null,
    ) {
        $this->cspNonceService = $cspNonceService ?? new CspNonceService(new RequestStack());
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => 'onKernelResponse',
        ];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();

        // 1. Content Security Policy (CSP)
        $mercureHost = '';
        if ($this->mercurePublicUrl !== '') {
            $parsed = parse_url($this->mercurePublicUrl);
            if (\array_key_exists('host', $parsed) && $parsed['host'] !== null) {
                $scheme = $parsed['scheme'] ?? 'https';
                $port = \array_key_exists('port', $parsed) && $parsed['port'] !== null ? ':' . $parsed['port'] : '';
                $mercureHost = $scheme . '://' . $parsed['host'] . $port;
            }
        }

        $emojiHost = '';
        if ($this->emojiBaseUrl !== '') {
            $parsed = parse_url($this->emojiBaseUrl);
            if (\array_key_exists('host', $parsed) && $parsed['host'] !== null) {
                $scheme = $parsed['scheme'] ?? 'https';
                $port = \array_key_exists('port', $parsed) && $parsed['port'] !== null ? ':' . $parsed['port'] : '';
                $emojiHost = $scheme . '://' . $parsed['host'] . $port;
            }
        }

        $connectSrc = "'self' " . $mercureHost;
        $imgSrc = "'self' data: https: http: " . $emojiHost; // Allow remote images/covers (Spotify, OpenGraph) and avatars
        $styleSrc = "'self' 'unsafe-inline' https://fonts.googleapis.com";
        $fontSrc = "'self' https://fonts.gstatic.com";
        $scriptSrc = sprintf("'self' 'nonce-%s'", $this->cspNonceService->getNonce());

        $csp = sprintf(
            "default-src 'self'; script-src %s; worker-src 'self' data:; style-src %s; img-src %s; font-src %s; connect-src %s; media-src 'self' data:; frame-ancestors 'none'; object-src 'none';",
            $scriptSrc,
            $styleSrc,
            $imgSrc,
            $fontSrc,
            $connectSrc,
        );

        $response->headers->set('Content-Security-Policy', $csp);

        // 2. Additional standard security headers
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), camera=(), microphone=()');
    }
}
