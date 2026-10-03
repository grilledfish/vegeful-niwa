<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['purchase_id', 'status', 'fax_number', 'document_snapshot', 'output_count', 'last_output_by', 'last_output_at', 'sent_by', 'sent_at', 'sent_note'])]
class PurchaseFaxDocument extends Model
{
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    public function lastOutputBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_output_by');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    protected function casts(): array
    {
        return ['document_snapshot' => 'array', 'output_count' => 'integer', 'last_output_at' => 'datetime', 'sent_at' => 'datetime'];
    }
}
