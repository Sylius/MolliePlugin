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

namespace Tests\Sylius\MolliePlugin\Unit\Controller\Shop;

use Mollie\Api\Endpoints\PaymentEndpoint;
use Mollie\Api\Resources\Payment;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\CustomerInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Sylius\Component\Order\Context\CartContextInterface;
use Sylius\Component\Resource\Repository\RepositoryInterface;
use Sylius\MolliePlugin\Client\MollieApiClient;
use Sylius\MolliePlugin\Controller\Shop\QrCodeAction;
use Sylius\MolliePlugin\Converter\IntToStringConverterInterface;
use Sylius\MolliePlugin\Entity\MollieGatewayConfigInterface;
use Sylius\MolliePlugin\Entity\OrderInterface;
use Sylius\MolliePlugin\Logger\MollieLoggerActionInterface;
use Sylius\MolliePlugin\Resolver\MollieApiClientKeyResolverInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class QrCodeActionTest extends TestCase
{
    private CartContextInterface&MockObject $cartContext;

    private MockObject&MollieApiClient $mollieApiClient;

    private MockObject&OrderRepositoryInterface $orderRepository;

    private MockObject&UrlGeneratorInterface $urlGenerator;

    private MockObject&RepositoryInterface $methodRepository;

    private UriSigner $uriSigner;

    private QrCodeAction $action;

    protected function setUp(): void
    {
        $this->cartContext = $this->createMock(CartContextInterface::class);
        $this->mollieApiClient = $this->createMock(MollieApiClient::class);
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $this->methodRepository = $this->createMock(RepositoryInterface::class);
        $this->uriSigner = new UriSigner('secret');

        $this->action = new QrCodeAction(
            $this->createMock(MollieLoggerActionInterface::class),
            $this->cartContext,
            $this->mollieApiClient,
            $this->createMock(MollieApiClientKeyResolverInterface::class),
            $this->orderRepository,
            $this->urlGenerator,
            $this->methodRepository,
            $this->createMock(IntToStringConverterInterface::class),
            $this->uriSigner,
        );
    }

    public function testItSignsTheRedirectUrlOfTheQrCodePayment(): void
    {
        $method = $this->createMock(MollieGatewayConfigInterface::class);
        $method->method('isQrCodeEnabled')->willReturn(true);
        $this->methodRepository->method('findOneBy')->with(['methodId' => 'bancontact'])->willReturn($method);

        $order = $this->createMock(OrderInterface::class);
        $order->method('getId')->willReturn(42);
        $order->method('getCurrencyCode')->willReturn('EUR');
        $order->method('getCustomer')->willReturn($this->createMock(CustomerInterface::class));
        $this->cartContext->method('getCart')->willReturn($order);

        $this->urlGenerator->method('generate')->willReturnMap([
            ['sylius_mollie_shop_payum', [], UrlGeneratorInterface::ABSOLUTE_URL, 'https://shop.example/en_US/complete-payment'],
            ['sylius_mollie_shop_payment_webhook', [], UrlGeneratorInterface::ABSOLUTE_URL, 'https://shop.example/en_US/update-payment'],
        ]);

        $molliePayment = new Payment($this->mollieApiClient);
        $molliePayment->id = 'tr_test';
        $molliePayment->details = (object) ['qrCode' => (object) ['src' => 'https://qr.example/code.png']];

        $payments = $this->createMock(PaymentEndpoint::class);
        $payments
            ->expects(self::once())
            ->method('create')
            ->with(self::callback(function (array $data): bool {
                self::assertStringContainsString('orderId=42', $data['redirectUrl']);
                self::assertTrue($this->uriSigner->check($data['redirectUrl']));
                self::assertSame('https://shop.example/en_US/update-payment?orderId=42', $data['webhookUrl']);

                return true;
            }))
            ->willReturn($molliePayment)
        ;
        $this->mollieApiClient->payments = $payments;

        $request = new Request(['paymentMethod' => 'bancontact']);
        $request->setSession(new Session(new MockArraySessionStorage()));

        $response = $this->action->createPayment($request);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testItRemovesTheQrCodeFromTheOrderWithTheGivenToken(): void
    {
        $order = $this->createMock(OrderInterface::class);
        $this->orderRepository->method('findOneByTokenValue')->with('TOKEN')->willReturn($order);

        $order->expects(self::once())->method('setQrCode')->with(null);
        $order->expects(self::once())->method('setMolliePaymentId')->with(null);
        $this->orderRepository->expects(self::once())->method('add')->with($order);

        $response = $this->action->removeQrCodeFromOrder(
            new Request(['orderToken' => 'TOKEN', 'shouldDeletePaymentId' => 'true']),
        );

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testItReturnsNotFoundWhenNoOrderMatchesTheGivenToken(): void
    {
        $this->cartContext->method('getCart')->willReturn($this->createMock(OrderInterface::class));
        $this->orderRepository->method('findOneByTokenValue')->with('TOKEN?utm_source=newsletter')->willReturn(null);

        $this->orderRepository->expects(self::never())->method('add');

        $response = $this->action->removeQrCodeFromOrder(
            new Request(['orderToken' => 'TOKEN?utm_source=newsletter', 'shouldDeletePaymentId' => 'true']),
        );

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }
}
