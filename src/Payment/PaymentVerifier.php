<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

use Psr\Log\LoggerInterface;
use X402\Bundle\Exception\FacilitatorException;
use X402\Bundle\Exception\PaymentSettlementFailedException;
use X402\Bundle\Exception\PaymentVerificationFailedException;
use X402\Bundle\Facilitator\FacilitatorClientInterface;

final readonly class PaymentVerifier
{
    public function __construct(
        private FacilitatorClientInterface $facilitatorClient,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Verifies the payment with the facilitator. Does not settle.
     *
     * @throws PaymentVerificationFailedException when the facilitator rejects the payment
     * @throws FacilitatorException               when the facilitator cannot be reached
     */
    public function verify(
        PaymentPayload $paymentPayload,
        PaymentRequirements $paymentRequirements,
    ): PaymentVerificationResult {
        try {
            $verifyResult = $this->facilitatorClient->verify($paymentPayload, $paymentRequirements);
        } catch (FacilitatorException $e) {
            $this->logger->error('Facilitator verify call failed.', ['exception' => $e]);

            throw $e;
        }

        if (!$verifyResult->isValid) {
            $reason = $verifyResult->invalidReason ?? 'Payment verification failed.';

            $this->logger->info('Payment verification rejected.', ['reason' => $reason]);

            throw new PaymentVerificationFailedException($reason);
        }

        $this->logger->info('Payment verified.', ['payer' => $verifyResult->payer]);

        return new PaymentVerificationResult(
            verified: true,
            payer: $verifyResult->payer,
        );
    }

    /**
     * Settles a previously verified payment with the facilitator.
     *
     * @throws PaymentSettlementFailedException when the facilitator rejects the settlement
     * @throws FacilitatorException             when the facilitator cannot be reached
     */
    public function settle(
        PaymentPayload $paymentPayload,
        PaymentRequirements $paymentRequirements,
    ): SettleResult {
        try {
            $settlement = $this->facilitatorClient->settle($paymentPayload, $paymentRequirements);
        } catch (FacilitatorException $e) {
            $this->logger->error('Facilitator settle call failed.', ['exception' => $e]);

            throw $e;
        }

        if (!$settlement->success) {
            $reason = $settlement->errorReason ?? 'Payment settlement failed.';

            $this->logger->error('Payment settlement rejected.', ['reason' => $reason]);

            throw new PaymentSettlementFailedException($reason);
        }

        $this->logger->info('Payment settled.', [
            'transaction' => $settlement->transaction,
            'payer' => $settlement->payer,
        ]);

        return $settlement;
    }
}
