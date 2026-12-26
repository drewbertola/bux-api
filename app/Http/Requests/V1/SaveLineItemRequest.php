<?php

namespace App\Http\Requests\V1;

use App\Http\Requests\LineItemRequest;
use Illuminate\Support\Arr;

/** The invoice comes from the URL, never the body, so it can't be changed here. */
class SaveLineItemRequest extends ResourceRequest
{
    protected function fullRules(): array
    {
        return Arr::except(LineItemRequest::rules(), ['id', 'invoiceId']);
    }

    protected function fieldMessages(): array
    {
        return LineItemRequest::messages();
    }
}
