<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use X402\Bundle\Event\PaymentSettledEvent;
use X402\Bundle\Exception\FacilitatorException;
use X402\Bundle\Exception\PaymentSettlementFailedException;
use X402\Bundle\Replay\ReplayGuardInterface;

/**
 * Settles a verified payment and owns the replay cleanup contract.
 *
 * This service is primarily useful with SettleMode::Manual. Applications must
 * call settle() after successful processing, or release() when they abandon
 * the verified payment without settling it.
 */
final readonly class PaymentSettlementService
{
    public function __construct(
        private PaymentVerifier $paymentVerifier,
        private ReplayGuardInterface $replayGuard,
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws PaymentSettlementFailedException
     * @throws FacilitatorException
     */
    public function settle(PaymentContext $context): SettleResult
    {
        try {
            $settlement = $this->paymentVerifier->settle($context->payload, $context->requirements);
        } catch (PaymentSettlementFailedException | FacilitatorException $exception) {
            $this->replayGuard->release($context->replayId);

            throw $exception;
        }

        try {
            $this->eventDispatcher->dispatch(
                new PaymentSettledEvent($context->payload, $context->requirements, $settlement),
            );
        } catch (\Throwable $exception) {
            // Settlement has already happened; releasing here could permit a
            // second settlement. Keep the replay claim and only log listener
            // failures.
            $this->logger->error('Payment settled event listener failed.', ['exception' => $exception]);
        }

        return $settlement;
    }

    /**
     * Releases a verified payment that will not be settled.
     */
    public function release(PaymentContext $context): void
    {
        $this->replayGuard->release($context->replayId);
    }
}
