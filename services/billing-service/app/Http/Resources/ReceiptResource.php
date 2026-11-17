<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReceiptResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'receipt_id' => $this->id,
            'order_id' => $this->order_id,
            'user_id' => $this->user_id,
            'items' => $this->items,
            'total' => $this->total,
            'tax_total' => $this->tax_total,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'created_at' => $this->created_at,
        ];
    }
}
