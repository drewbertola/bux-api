<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    use HasFactory;

    protected $table = 'invoice';

    protected $fillable = [
        'user_id',
        'customerId',
        'amount',
        'date',
        'emailed',
        'note',
    ];

    protected $hidden = [
        'user_id',
        'created_at',
        'updated_at',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customerId');
    }

    public function lineItems()
    {
        return $this->hasMany(LineItem::class, 'invoiceId');
    }

    /** Sets the invoice amount to the sum of its line items. */
    public function recalculateAmount(): void
    {
        $total = DB::table('line_item')
            ->where('invoiceId', $this->id)
            ->selectRaw('sum(ifnull(quantity, 0) * ifnull(price, 0)) as total')
            ->value('total');

        $this->update(['amount' => $total ?? 0]);
    }
}
