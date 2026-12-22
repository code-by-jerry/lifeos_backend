<?php

declare(strict_types=1);

namespace App\Domain\Freelance\Models;

use App\Support\Concerns\HasUlidPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $ulid
 * @property int $invoice_id
 * @property string $description
 * @property int $quantity
 * @property int $unit_price_amount
 * @property int $total_amount
 */
#[Fillable(['ulid', 'invoice_id', 'description', 'quantity', 'unit_price_amount', 'total_amount'])]
#[Hidden(['id', 'invoice_id'])]
final class InvoiceItem extends Model
{
    use HasUlidPublicId;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_amount' => 'integer',
            'total_amount' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
