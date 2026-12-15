<?php

namespace App\Enums;

enum DebtDirection: string
{
    case IOwe = 'i_owe';
    case OwedToMe = 'owed_to_me';

    public function label(): string
    {
        return match ($this) {
            self::IOwe => __('Mənim borcum'),
            self::OwedToMe => __('Mənə borclu'),
        };
    }

    /**
     * Type of the transaction written when the money changes hands at the start:
     * borrowing brings money in, lending takes it out.
     */
    public function disbursementType(): TransactionType
    {
        return match ($this) {
            self::IOwe => TransactionType::Income,
            self::OwedToMe => TransactionType::Expense,
        };
    }

    /**
     * Type of the transaction written for each repayment: the opposite of the disbursement.
     */
    public function repaymentType(): TransactionType
    {
        return match ($this) {
            self::IOwe => TransactionType::Expense,
            self::OwedToMe => TransactionType::Income,
        };
    }

    /**
     * Where repayments are written, for buttons and hints ("Xərclərə yaz").
     */
    public function ledgerLabel(): string
    {
        return match ($this) {
            self::IOwe => __('Xərclərə yaz'),
            self::OwedToMe => __('Gəlirlərə yaz'),
        };
    }

    public function counterpartyLabel(): string
    {
        return match ($this) {
            self::IOwe => __('Kimdən borc almısınız'),
            self::OwedToMe => __('Kimə borc vermisiniz'),
        };
    }
}
