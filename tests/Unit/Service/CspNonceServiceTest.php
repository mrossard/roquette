<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\CspNonceService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class CspNonceServiceTest extends TestCase
{
    #[Test]
    public function returnsSameNonceWithinSameRequestAndFreshNonceAcrossRequests(): void
    {
        $stack = new RequestStack();
        $service = new CspNonceService($stack);

        $request1 = new Request();
        $stack->push($request1);
        $nonce1a = $service->getNonce();
        $nonce1b = $service->getNonce();
        static::assertSame($nonce1a, $nonce1b);
        static::assertNotSame('', $nonce1a);
        $stack->pop();

        $request2 = new Request();
        $stack->push($request2);
        $nonce2 = $service->getNonce();
        static::assertNotSame($nonce1a, $nonce2);
        $stack->pop();
    }

    #[Test]
    public function resetClearsFallbackNonceOutsideRequestContext(): void
    {
        $service = new CspNonceService(new RequestStack());

        $nonce1 = $service->getNonce();
        static::assertSame($nonce1, $service->getNonce());

        $service->reset();
        $nonce2 = $service->getNonce();
        static::assertNotSame($nonce1, $nonce2);
    }
}
