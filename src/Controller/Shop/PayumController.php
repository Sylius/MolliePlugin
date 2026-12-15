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

namespace Sylius\MolliePlugin\Controller\Shop;

use Doctrine\ORM\EntityManagerInterface;
use Payum\Core\Model\GatewayConfigInterface;
use Payum\Core\Payum;
use Payum\Core\Security\GenericTokenFactoryInterface;
use Payum\Core\Security\TokenInterface;
use SM\Factory\FactoryInterface;
use Sylius\Abstraction\StateMachine\StateMachineInterface;
use Sylius\Abstraction\StateMachine\WinzouStateMachineAdapter;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Core\OrderCheckoutTransitions;
use Sylius\Component\Order\Repository\OrderRepositoryInterface;
use Sylius\MolliePlugin\Entity\OrderInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\UriSigner;
use Symfony\Component\Routing\RouterInterface;

final class PayumController
{
    private const CHECKOUT_STATE_COMPLETED_STATUS = 'completed';

    private const STATE_MACHINE_COMPLETE_STATE = 'complete';

    public function __construct(
        private readonly Payum $payum,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly RouterInterface $router,
        private readonly FactoryInterface|StateMachineInterface $stateMachineFactory,
        private readonly EntityManagerInterface $entityManager,
        private readonly UriSigner $uriSigner,
    ) {
        if ($this->stateMachineFactory instanceof FactoryInterface) {
            trigger_deprecation(
                'sylius/mollie-plugin',
                '2.2',
                sprintf(
                    'Passing an instance of "%s" as the fourth argument is deprecated. It will accept only instances of "%s" in MolliePlugin 3.0. The argument name will change from "stateMachineFactory" to "stateMachine".',
                    FactoryInterface::class,
                    StateMachineInterface::class,
                ),
            );
        }
    }

    public function __invoke(Request $request): Response
    {
        if (!$this->uriSigner->checkRequest($request)) {
            throw new NotFoundHttpException('Order not found.');
        }

        $orderId = $request->get('orderId');
        /** @var OrderInterface|null $order */
        $order = $this->orderRepository->findOneBy(['id' => $orderId]);

        if (null === $order) {
            throw new NotFoundHttpException(sprintf('Order with id "%s" does not exist.', $orderId));
        }

        $this->updateOrder($order);
        $request->getSession()->set('sylius_order_id', $order->getId());
        $payment = $order->getLastPayment();
        if (null === $payment) {
            $url = $this->router->generate('sylius_shop_order_thank_you');

            return new RedirectResponse($url);
        }
        $redirectOptions = ['route' => 'sylius_shop_order_after_pay'];
        $token = $this->provideTokenBasedOnPayment($payment, $redirectOptions);

        return new RedirectResponse($token->getTargetUrl());
    }

    private function updateOrder(OrderInterface $resource): void
    {
        if ($resource->getCheckoutState() !== self::CHECKOUT_STATE_COMPLETED_STATUS) {
            $this->entityManager->beginTransaction();
            $stateMachine = $this->getStateMachine();
            $stateMachine->apply($resource, OrderCheckoutTransitions::GRAPH, self::STATE_MACHINE_COMPLETE_STATE);
            $this->entityManager->commit();
        }
    }

    /** @param array<string, mixed> $redirectOptions */
    private function provideTokenBasedOnPayment(PaymentInterface $payment, array $redirectOptions): TokenInterface
    {
        /** @var PaymentMethodInterface $paymentMethod */
        $paymentMethod = $payment->getMethod();

        /** @var GatewayConfigInterface $gatewayConfig */
        $gatewayConfig = $paymentMethod->getGatewayConfig();

        if (isset($gatewayConfig->getConfig()['use_authorize']) && true === (bool) $gatewayConfig->getConfig()['use_authorize']) {
            $token = $this->getTokenFactory()->createAuthorizeToken(
                $gatewayConfig->getGatewayName(),
                $payment,
                $redirectOptions['route']
                ?? null,
                $redirectOptions['parameters']
                ?? [],
            );
        } else {
            $token = $this->getTokenFactory()->createCaptureToken(
                $gatewayConfig->getGatewayName(),
                $payment,
                $redirectOptions['route']
                ?? null,
                $redirectOptions['parameters']
                ?? [],
            );
        }

        return $token;
    }

    private function getTokenFactory(): GenericTokenFactoryInterface
    {
        return $this->payum->getTokenFactory();
    }

    private function getStateMachine(): StateMachineInterface
    {
        if ($this->stateMachineFactory instanceof FactoryInterface) {
            return new WinzouStateMachineAdapter($this->stateMachineFactory);
        }

        return $this->stateMachineFactory;
    }
}
