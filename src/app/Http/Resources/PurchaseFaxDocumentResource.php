<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseFaxDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'purchase_id' => $this->purchase_id, 'status' => $this->status,
            'fax_number' => $this->fax_number, 'document' => $this->document_snapshot,
            'output_count' => $this->output_count, 'last_output_by' => $this->last_output_by,
            'last_output_at' => $this->last_output_at?->toISOString(), 'sent_by' => $this->sent_by,
            'sent_at' => $this->sent_at?->toISOString(), 'sent_note' => $this->sent_note,
            'print_url' => route('purchase-fax-documents.print', ['purchaseFaxDocument' => $this->id]),
        ];
    }
}
