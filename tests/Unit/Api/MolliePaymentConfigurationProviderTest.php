<?php

/*
 * This file is part of the Sylius Mollie Plugin package.
 *
 * (c) Sylius Sp. z o.o.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\Sylius\MolliePlugin\Unit\Api;

use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\MolliePlugin\Api\MolliePaymentConfigurationProvider;
use Symfony\Component\HttpKernel\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class MolliePaymentConfigurationProviderTest extends TestCase
{
    public function testItSignsTheRedirectUrl(): void
    {
        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnMap([
            ['sylius_mollie_plugin_payum', [], UrlGeneratorInterface::ABSOLUTE_URL, 'https://shop.example/en_US/complete-payment'],
            ['sylius_mollie_plugin_payment_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL, 'https://shop.example/en_US/update-payment'],
        ]);

        $order = $this->createMock(OrderInterface::class);
        $order->method('getId')->willReturn(42);

        $payment = $this->createMock(PaymentInterface::class);
        $payment->method('getOrder')->willReturn($order);
        $payment->method('getDetails')->willReturn([]);

        $uriSigner = new UriSigner('secret');

        $configuration = (new MolliePaymentConfigurationProvider($urlGenerator, $uriSigner))->provideConfiguration($payment);

        self::assertStringStartsWith('https://shop.example/en_US/complete-payment?', $configuration['redirectUrl']);
        self::assertStringContainsString('orderId=42', $configuration['redirectUrl']);
        self::assertTrue($uriSigner->check($configuration['redirectUrl']));
        self::assertSame('https://shop.example/en_US/update-payment?orderId=42', $configuration['webhookUrl']);
    }
}
