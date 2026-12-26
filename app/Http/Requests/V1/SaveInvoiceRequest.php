<?php

namespace App\Http\Requests\V1;

use App\Http\Requests\InvoiceRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class SaveInvoiceRequest extends ResourceRequest
{
    protected function fullRules(): array
    {
        return array_merge(Arr::except(InvoiceRequest::rules(), ['id']), [
            'customerId' => [
                'required',
                'integer',
                Rule::exists('customer', 'id')->where('user_id', $this->user()->id),
            ],
        ]);
    }

    protected function fieldMessages(): array
    {
        return InvoiceRequest::messages() + ['customerId.exists' => 'Customer not found.'];
    }
}
