<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SavePaymentRequest;
use App\Http\Resources\V1\PaymentResource;
use App\Models\Customer;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return PaymentResource::collection(
            Payment::where('user_id', $request->user()->id)->with('customer')->orderByDesc('id')->get()
        );
    }

    /** The payments of one customer, newest first. */
    public function forCustomer(Customer $customer): AnonymousResourceCollection
    {
        return PaymentResource::collection(
            Payment::where('user_id', $customer->user_id)->where('customerId', $customer->id)
                ->with('customer')->orderByDesc('id')->get()
        );
    }

    public function store(SavePaymentRequest $request)
    {
        $payment = Payment::create($request->validated() + ['user_id' => $request->user()->id]);

        return (new PaymentResource($payment->refresh()->load('customer')))
            ->response()
            ->header('Location', route('v1.payments.show', $payment));
    }

    public function show(Payment $payment): PaymentResource
    {
        return new PaymentResource($payment->load('customer'));
    }

    public function update(SavePaymentRequest $request, Payment $payment): PaymentResource
    {
        $payment->update($request->validated());

        return new PaymentResource($payment->refresh()->load('customer'));
    }

    public function destroy(Payment $payment): Response
    {
        $payment->delete();

        return response()->noContent();
    }
}
