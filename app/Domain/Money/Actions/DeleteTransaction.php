<?php

declare(strict_types=1);

namespace App\Domain\Money\Actions;

use App\Domain\Money\Models\Transaction;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class DeleteTransaction
{
    public function handle(Transaction $transaction): void
    {
        if ($transaction->isLinked()) {
            throw new ConflictHttpException(
                'This transaction is linked to a loan payment or savings contribution. Delete it from the linked module instead.',
            );
        }

        $transaction->delete();
    }
}
