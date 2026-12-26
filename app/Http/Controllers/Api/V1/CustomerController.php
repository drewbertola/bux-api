<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SaveCustomerRequest;
use App\Http\Resources\V1\CustomerResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\CustomerLedger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CustomerController extends Controller
{
    /** Every customer with the balance they owe and their latest invoice. */
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => CustomerLedger::summaries($request->user()->id)]);
    }

    public function store(SaveCustomerRequest $request): JsonResponse
    {
        $customer = Customer::create($request->validated() + ['user_id' => $request->user()->id]);

        return (new CustomerResource($customer->refresh()))
            ->response()
            ->header('Location', route('v1.customers.show', $customer));
    }

    public function show(Customer $customer): CustomerResource
    {
        return new CustomerResource($customer);
    }

    public function update(SaveCustomerRequest $request, Customer $customer): CustomerResource
    {
        $customer->update($request->validated());

        return new CustomerResource($customer->refresh());
    }

    /** A customer with history can't be deleted, because that would erase records. Archive it instead. */
    public function destroy(Customer $customer): Response
    {
        $hasHistory = Invoice::where('customerId', $customer->id)->exists()
            || Payment::where('customerId', $customer->id)->exists();

        abort_if($hasHistory, 409, 'This customer has invoices or payments. Archive the customer instead of deleting it.');

        $customer->delete();

        return response()->noContent();
    }

    /** The customer's invoices and payments in date order with a running balance. */
    public function statement(Customer $customer): JsonResponse
    {
        return response()->json(['data' => [
            'customer' => new CustomerResource($customer),
        ] + CustomerLedger::statement($customer)]);
    }
}
