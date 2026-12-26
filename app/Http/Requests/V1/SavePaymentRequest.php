<?php

namespace App\Http\Requests\V1;

use App\Http\Requests\PaymentRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class SavePaymentRequest extends ResourceRequest
{
    protected function fullRules(): array
    {
        return array_merge(Arr::except(PaymentRequest::rules(), ['id']), [
            'customerId' => [
                'required',
                'integer',
                Rule::exists('customer', 'id')->where('user_id', $this->user()->id),
            ],
        ]);
    }

    protected function fieldMessages(): array
    {
        return PaymentRequest::messages() + ['customerId.exists' => 'Customer not found.'];
    }
}
