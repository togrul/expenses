<?php

namespace App\Actions\Debts;

use App\Actions\Categories\CreateDefaultCategories;
use App\Models\Category;
use App\Models\Debt;
use App\Models\Transaction;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class RecordDebtDisbursement
{
    /**
     * Write the money that changed hands into the balance, linked to the debt:
     * borrowed money is income ("Alınan borc"), lent money is an expense ("Verilən borc").
     * Repayments later go the opposite way, so the debt nets out to zero over its life.
     */
    public function handle(Debt $debt, int $amount, CarbonInterface $occurredOn, ?string $note = null): Transaction
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => __('Məbləğ müsbət olmalıdır.')]);
        }

        $user = $debt->user;

        return $user->transactions()->create([
            'type' => $debt->direction->disbursementType(),
            'amount' => $amount,
            'currency' => $debt->currency,
            'category_id' => CreateDefaultCategories::systemCategory($user, $debt->isReceivable() ? Category::DebtLentKey : Category::DebtReceivedKey)->id,
            'occurred_on' => $occurredOn,
            'note' => $note ?: self::defaultNote($debt),
            'source_type' => $debt->getMorphClass(),
            'source_id' => $debt->id,
        ]);
    }

    /**
     * Record the original amount of a debt that has no disbursement yet (debts added before this existed).
     */
    public function initial(Debt $debt): ?Transaction
    {
        if ($debt->disbursements()->exists()) {
            return null;
        }

        $amount = $debt->isLoan() ? (int) $debt->principal : $debt->total_amount;

        return $this->handle($debt, $amount, $debt->started_on ?? $debt->created_at ?? now());
    }

    /**
     * Keep a single, untouched disbursement in step with an edited debt amount / start date.
     */
    public function sync(Debt $debt, int $previousAmount): void
    {
        $disbursements = $debt->disbursements()->get();

        if ($disbursements->count() !== 1 || $disbursements->first()->amount !== $previousAmount) {
            return;
        }

        $disbursements->first()->update([
            'amount' => $debt->isLoan() ? (int) $debt->principal : $debt->total_amount,
            'occurred_on' => $debt->started_on ?? $disbursements->first()->occurred_on,
        ]);
    }

    private static function defaultNote(Debt $debt): string
    {
        return match (true) {
            $debt->isLoan() => __(':name — kredit alındı', ['name' => $debt->counterparty]),
            $debt->isReceivable() => __(':name — borc verildi', ['name' => $debt->counterparty]),
            default => __(':name — borc alındı', ['name' => $debt->counterparty]),
        };
    }
}
