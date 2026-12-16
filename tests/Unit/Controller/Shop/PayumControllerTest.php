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

use Doctrine\ORM\EntityManagerInterface;
use Payum\Core\Payum;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Component\Core\OrderCheckoutTransitions;
use Sylius\Component\Order\Repository\OrderRepositoryInterface;
use Sylius\MolliePlugin\Controller\Shop\PayumController;
use Sylius\MolliePlugin\Entity\OrderInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\RouterInterface;

final class PayumControllerTest extends TestCase
{
    private const URL = 'https://shop.example/en_US/complete-payment';

    private MockObject&OrderRepositoryInterface $orderRepository;

    private MockObject&RouterInterface $router;

    private MockObject&StateMachineInterface $stateMachine;

    private UriSigner $uriSigner;

    private PayumController $controller;

    protected function setUp(): void
    {
        $this->orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $this->router = $this->createMock(RouterInterface::class);
        $this->stateMachine = $this->createMock(StateMachineInterface::class);
        $this->uriSigner = new UriSigner('secret');

        $this->controller = new PayumController(
            $this->createMock(Payum::class),
            $this->orderRepository,
            $this->router,
            $this->stateMachine,
            $this->createMock(EntityManagerInterface::class),
            $this->uriSigner,
        );
    }

    public function testItThrowsNotFoundWhenTheUrlIsNotSigned(): void
    {
        $this->orderRepository->expects(self::never())->method('findOneBy');
        $this->stateMachine->expects(self::never())->method('apply');

        $request = $this->createRequest(self::URL . '?orderId=42');

        try {
            ($this->controller)($request);
            self::fail('Expected the unsigned request to be rejected.');
        } catch (NotFoundHttpException) {
            self::assertFalse($request->getSession()->has('sylius_order_id'));
        }
    }

    public function testItThrowsNotFoundWhenTheSignatureIsInvalid(): void
    {
        $this->orderRepository->expects(self::never())->method('findOneBy');
        $this->stateMachine->expects(self::never())->method('apply');

        $this->expectException(NotFoundHttpException::class);

        ($this->controller)($this->createRequest(self::URL . '?orderId=42&_hash=invalid'));
    }

    public function testItThrowsNotFoundWhenTheSignatureWasIssuedForAnotherOrder(): void
    {
        $this->orderRepository->expects(self::never())->method('findOneBy');
        $this->stateMachine->expects(self::never())->method('apply');

        $signedUrl = $this->uriSigner->sign(self::URL . '?orderId=42');

        $this->expectException(NotFoundHttpException::class);

        ($this->controller)($this->createRequest(str_replace('orderId=42', 'orderId=43', $signedUrl)));
    }

    public function testItCompletesTheCheckoutOfTheOrderFromTheSignedUrl(): void
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getId')->willReturn(42);
        $order->method('getCheckoutState')->willReturn('payment_selected');
        $order->method('getLastPayment')->willReturn(null);

        $this->orderRepository->method('findOneBy')->with(['id' => '42'])->willReturn($order);
        $this->router->method('generate')->with('sylius_shop_order_thank_you')->willReturn('/en_US/order/thank-you');

        $this->stateMachine
            ->expects(self::once())
            ->method('apply')
            ->with($order, OrderCheckoutTransitions::GRAPH, OrderCheckoutTransitions::TRANSITION_COMPLETE)
        ;

        $request = $this->createRequest($this->uriSigner->sign(self::URL . '?orderId=42'));

        $response = ($this->controller)($request);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/en_US/order/thank-you', $response->getTargetUrl());
        self::assertSame(42, $request->getSession()->get('sylius_order_id'));
    }

    public function testItDoesNotCompleteTheCheckoutOfAnAlreadyCompletedOrder(): void
    {
        $order = $this->createMock(OrderInterface::class);
        $order->method('getId')->willReturn(42);
        $order->method('getCheckoutState')->willReturn('completed');
        $order->method('getLastPayment')->willReturn(null);

        $this->orderRepository->method('findOneBy')->with(['id' => '42'])->willReturn($order);
        $this->router->method('generate')->with('sylius_shop_order_thank_you')->willReturn('/en_US/order/thank-you');

        $this->stateMachine->expects(self::never())->method('apply');

        $request = $this->createRequest($this->uriSigner->sign(self::URL . '?orderId=42'));

        $response = ($this->controller)($request);

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(42, $request->getSession()->get('sylius_order_id'));
    }

    private function createRequest(string $url): Request
    {
        $request = Request::create($url);
        $request->setSession(new Session(new MockArraySessionStorage()));

        return $request;
    }
}
