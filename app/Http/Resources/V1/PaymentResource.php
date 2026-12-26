<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customerId' => (int) $this->customerId,
            'customerName' => $this->customer?->name,
            'customerBillingEmail' => $this->customer?->billingEmail,
            'amount' => (float) $this->amount,
            'date' => $this->date,
            'method' => $this->method,
            'number' => $this->number,
        ];
    }
}
