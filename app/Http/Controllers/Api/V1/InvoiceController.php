<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SaveInvoiceRequest;
use App\Http\Resources\V1\InvoiceResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Pdf\Invoice as InvoicePdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return InvoiceResource::collection($this->newestFirst(
            Invoice::where('user_id', $request->user()->id)
        ));
    }

    /** The invoices of one customer, newest first. */
    public function forCustomer(Customer $customer): AnonymousResourceCollection
    {
        return InvoiceResource::collection($this->newestFirst(
            Invoice::where('user_id', $customer->user_id)->where('customerId', $customer->id)
        ));
    }

    public function store(SaveInvoiceRequest $request)
    {
        $invoice = Invoice::create($request->validated() + ['user_id' => $request->user()->id]);

        return (new InvoiceResource($invoice->refresh()->load('customer')))
            ->response()
            ->header('Location', route('v1.invoices.show', $invoice));
    }

    public function show(Invoice $invoice): InvoiceResource
    {
        return new InvoiceResource($invoice->load('customer'));
    }

    /** PUT replaces the invoice's fields; PATCH changes only those sent, such as `emailed`. */
    public function update(SaveInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        $invoice->update($request->validated());

        return new InvoiceResource($invoice->refresh()->load('customer'));
    }

    /** Deleting an invoice deletes its line items with it. */
    public function destroy(Invoice $invoice): Response
    {
        DB::transaction(function () use ($invoice) {
            $invoice->lineItems()->delete();
            $invoice->delete();
        });

        return response()->noContent();
    }

    public function pdf(Invoice $invoice): Response
    {
        $result = InvoicePdf::render($invoice, $invoice->lineItems()->get(), $invoice->customer);

        return response($result->pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$result->file.'"',
        ]);
    }

    private function newestFirst(Builder $query)
    {
        return $query->with('customer')->orderByDesc('id')->get();
    }
}
