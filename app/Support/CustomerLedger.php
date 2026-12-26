<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** The money views of a customer: the list with balances, and one customer's statement. */
class CustomerLedger
{
    /**
     * Every customer of a user with the balance they owe and their latest invoice.
     *
     * @return list<array<string, mixed>>
     */
    public static function summaries(int $userId): array
    {
        $invoice = DB::table('invoice')
            ->where('user_id', $userId)
            ->select('customerId',
                DB::raw('max(id) as id'),
                DB::raw('sum(amount) as amount'),
                DB::raw('max(date) as date'))
            ->groupBy('customerId');

        $payment = DB::table('payment')
            ->where('user_id', $userId)
            ->select('customerId', DB::raw('sum(amount) as amount'))
            ->groupBy('customerId');

        return DB::table('customer')
            ->where('customer.user_id', $userId)
            ->select(
                'customer.id as id',
                'customer.archive as archive',
                'customer.name as name',
                'customer.primaryContact as primaryContact',
                'customer.primaryEmail as primaryEmail',
                'customer.primaryPhone as primaryPhone',
                DB::raw('ifnull(i.id, 0) as lastInvId'),
                DB::raw("ifnull(i.date, '') as lastInvDate"),
                DB::raw('ifnull(p.amount, 0) - ifnull(i.amount, 0) as balance')
            )
            ->leftJoinSub($invoice, 'i', fn (JoinClause $join) => $join->on('customer.id', '=', 'i.customerId'))
            ->leftJoinSub($payment, 'p', fn (JoinClause $join) => $join->on('customer.id', '=', 'p.customerId'))
            ->orderBy('customer.id')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'archive' => $row->archive,
                'name' => $row->name,
                'primaryContact' => $row->primaryContact,
                'primaryEmail' => $row->primaryEmail,
                'primaryPhone' => $row->primaryPhone,
                'lastInvId' => (int) $row->lastInvId,
                'lastInvDate' => $row->lastInvDate,
                'balance' => (float) $row->balance,
            ])
            ->all();
    }

    /**
     * Invoices and payments in date order with a running balance. Invoices count
     * against the customer, so their amounts are negative.
     *
     * @return array{transactions: list<array<string, mixed>>, invoiceTotal: float, paymentTotal: float}
     */
    public static function statement(Customer $customer): array
    {
        $entries = [];
        $invoiceTotal = 0.0;
        $paymentTotal = 0.0;

        Invoice::where('customerId', $customer->id)->where('user_id', $customer->user_id)->get()
            ->each(function (Invoice $invoice) use (&$entries, &$invoiceTotal) {
                $amount = -1 * (float) $invoice->amount;
                $invoiceTotal += $amount;
                $entries[] = ['id' => $invoice->id, 'customerId' => $invoice->customerId, 'type' => 'Invoice', 'date' => $invoice->date, 'amount' => $amount];
            });

        Payment::where('customerId', $customer->id)->where('user_id', $customer->user_id)->get()
            ->each(function (Payment $payment) use (&$entries, &$paymentTotal) {
                $amount = (float) $payment->amount;
                $paymentTotal += $amount;
                $entries[] = ['id' => $payment->id, 'customerId' => $payment->customerId, 'type' => 'Payment', 'date' => $payment->date, 'amount' => $amount];
            });

        usort($entries, fn ($a, $b) => $a['date'] <=> $b['date']);

        $balance = 0.0;

        foreach ($entries as &$entry) {
            $balance += $entry['amount'];
            $entry['balance'] = $balance;
        }

        unset($entry);

        return [
            'transactions' => $entries,
            'invoiceTotal' => $invoiceTotal,
            'paymentTotal' => $paymentTotal,
        ];
    }
}
