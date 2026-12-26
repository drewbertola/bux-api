<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SaveLineItemRequest;
use App\Http\Resources\V1\LineItemResource;
use App\Models\Invoice;
use App\Models\LineItem;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Line items live under their invoice for listing and creating, and are
 * addressed on their own to read, change or delete one. Every change
 * recalculates the invoice amount.
 */
class LineItemController extends Controller
{
    public function index(Invoice $invoice): AnonymousResourceCollection
    {
        return LineItemResource::collection($invoice->lineItems()->with('invoice')->get());
    }

    public function store(SaveLineItemRequest $request, Invoice $invoice)
    {
        $lineItem = $invoice->lineItems()->create($request->validated() + ['user_id' => $invoice->user_id]);
        $invoice->recalculateAmount();

        return (new LineItemResource($lineItem->refresh()->load('invoice')))
            ->response()
            ->header('Location', route('v1.line-items.show', $lineItem));
    }

    public function show(LineItem $lineItem): LineItemResource
    {
        return new LineItemResource($lineItem->load('invoice'));
    }

    public function update(SaveLineItemRequest $request, LineItem $lineItem): LineItemResource
    {
        $lineItem->update($request->validated());
        $lineItem->invoice->recalculateAmount();

        return new LineItemResource($lineItem->refresh()->load('invoice'));
    }

    public function destroy(LineItem $lineItem): Response
    {
        $invoice = $lineItem->invoice;
        $lineItem->delete();
        $invoice->recalculateAmount();

        return response()->noContent();
    }
}
