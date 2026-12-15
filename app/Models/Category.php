<?php

namespace App\Models;

use App\Enums\TransactionType;
use Carbon\CarbonInterface;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $user_id
 * @property TransactionType $type
 * @property string $name
 * @property string|null $system_key
 * @property string|null $color
 * @property string|null $icon
 * @property int $sort_order
 * @property CarbonInterface|null $archived_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable(['type', 'name', 'system_key', 'color', 'icon', 'sort_order', 'archived_at'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /** Expense: repayment of money I owe. */
    public const string DebtPaymentKey = 'debt_payment';

    /** Income: money I borrowed (a liability, not earnings). */
    public const string DebtReceivedKey = 'debt_received';

    /** Expense: money I lent to someone (a receivable, not spending). */
    public const string DebtLentKey = 'debt_lent';

    /** Income: money someone paid back to me. */
    public const string DebtCollectionKey = 'debt_collection';

    /**
     * Keys of the categories used by automatically created debt transactions.
     *
     * @var list<string>
     */
    public const array DebtKeys = [self::DebtPaymentKey, self::DebtReceivedKey, self::DebtLentKey, self::DebtCollectionKey];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'archived_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @param  Builder<Category>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<Category>  $query
     */
    #[Scope]
    protected function ofType(Builder $query, TransactionType $type): void
    {
        $query->where('type', $type);
    }

    /**
     * @param  Builder<Category>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }
}
