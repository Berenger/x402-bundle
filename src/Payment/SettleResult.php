<?php

declare(strict_types=1);

namespace X402\Bundle\Payment;

final readonly class SettleResult
{
    public function __construct(
        public bool $success,
        public string $transaction,
        public string $network,
        public ?string $errorReason = null,
        public ?string $payer = null,
        public ?string $amount = null,
    ) {
    }

    public function toHeader(): string
    {
        $data = [
            'success' => $this->success,
            'transaction' => $this->transaction,
            'network' => $this->network,
        ];

        if ($this->errorReason !== null) {
            $data['errorReason'] = $this->errorReason;
        }

        if ($this->payer !== null) {
            $data['payer'] = $this->payer;
        }

        if ($this->amount !== null) {
            $data['amount'] = $this->amount;
        }

        return base64_encode(json_encode($data, \JSON_THROW_ON_ERROR));
    }
}
