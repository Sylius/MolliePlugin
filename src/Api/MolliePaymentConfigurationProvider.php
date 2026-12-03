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

namespace Sylius\MolliePlugin\Api;

use Sylius\Bundle\PayumBundle\Model\GatewayConfigInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class MolliePaymentConfigurationProvider
{
    private const MOLLIE_PAYMENT_METHOD_NAME = 'mollie';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly ?UriSigner $uriSigner = null,
    ) {
        if (null === $this->uriSigner) {
            trigger_deprecation(
                'sylius/mollie-plugin',
                '3.3',
                'Not passing UriSigner to %s is deprecated and will be required from 4.0. ' .
                'Without it the redirect URL is not signed and the "sylius_mollie_shop_payum" route rejects it.',
                self::class,
            );
        }
    }

    public function supports(PaymentMethodInterface $paymentMethod): bool
    {
        /** @var GatewayConfigInterface $gatewayConfig */
        $gatewayConfig = $paymentMethod->getGatewayConfig();

        return $gatewayConfig->getFactoryName() === self::MOLLIE_PAYMENT_METHOD_NAME;
    }

    /**
     * @return array{
     *     method: ?string,
     *     issuer: ?string,
     *     cardToken: ?string,
     *     amount: mixed,
     *     customerId: mixed,
     *     description: ?string,
     *     redirectUrl: string,
     *     webhookUrl: string,
     *     metadata: ?array<string, mixed>,
     *     locale: ?string
     * }
     */
    public function provideConfiguration(PaymentInterface $payment): array
    {
        /** @var OrderInterface $order */
        $order = $payment->getOrder();

        $details = $payment->getDetails();
        $methodName = $details['molliePaymentMethods'] ?? null;

        if ($methodName === null || $methodName === '') {
            if (isset($details['metadata']['molliePaymentMethods'])) {
                $methodName = $details['metadata']['molliePaymentMethods'];
            }
        }

        $redirectUrl = $this->urlGenerator->generate('sylius_mollie_shop_payum', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $webhookUrl = $this->urlGenerator->generate('sylius_mollie_shop_payment_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $redirectUrl .= '?orderId=' . $order->getId();
        $webhookUrl .= '?orderId=' . $order->getId();

        return [
            'method' => $methodName,
            'issuer' => $details['selected_issuer'] ?? null,
            'cardToken' => $details['metadata']['cartToken'] ?? null,
            'amount' => $details['amount'] ?? null,
            'customerId' => $details['customerId'] ?? null,
            'description' => $details['description'] ?? null,
            'redirectUrl' => $this->uriSigner?->sign($redirectUrl) ?? $redirectUrl,
            'webhookUrl' => $webhookUrl,
            'metadata' => $details['metadata'] ?? null,
            'locale' => $details['locale'] ?? null,
        ];
    }
}
