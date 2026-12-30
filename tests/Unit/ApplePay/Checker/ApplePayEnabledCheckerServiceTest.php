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

namespace Tests\Sylius\MolliePlugin\Unit\ApplePay\Checker;

use PHPUnit\Framework\TestCase;
use Sylius\Component\Payment\Resolver\PaymentMethodsResolverInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class ApplePayEnabledCheckerServiceTest extends TestCase
{
    public function testCheckerReceivesTheDefaultPaymentMethodsResolver(): void
    {
        $resolver = $this->createMock(PaymentMethodsResolverInterface::class);

        $container = new ContainerBuilder();
        (new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 4) . '/config/services/apple_pay')))->load('checker.php');

        $container->register('sylius_mollie.repository.mollie_gateway_config', RepositoryInterface::class)->setSynthetic(true)->setPublic(true);
        $container->register('sylius.resolver.payment_methods.default', PaymentMethodsResolverInterface::class)->setSynthetic(true)->setPublic(true);
        $container->compile();

        $container->set('sylius_mollie.repository.mollie_gateway_config', $this->createMock(RepositoryInterface::class));
        $container->set('sylius.resolver.payment_methods.default', $resolver);

        $checker = $container->get('sylius_mollie.apple_pay.checker.apple_pay_enabled');

        $this->assertSame($resolver, (new \ReflectionProperty($checker, 'paymentMethodsResolver'))->getValue($checker));
    }
}
