<?php

namespace App\Http\Requests\V1;

use App\Http\Requests\CustomerRequest;
use Illuminate\Support\Arr;

class SaveCustomerRequest extends ResourceRequest
{
    protected function fullRules(): array
    {
        return Arr::except(CustomerRequest::rules(), ['id']);
    }

    protected function fieldMessages(): array
    {
        return CustomerRequest::messages();
    }
}
