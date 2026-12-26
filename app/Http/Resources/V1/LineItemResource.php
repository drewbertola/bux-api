<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LineItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoiceId' => (int) $this->invoiceId,
            'customerId' => (int) $this->customerId,
            'description' => $this->description,
            'price' => (float) $this->price,
            'quantity' => (float) $this->quantity,
            'units' => $this->units,
            // the invoice total after this item, so a client can show it without another call
            'invoiceAmount' => (float) $this->invoice?->amount,
        ];
    }
}
