<?php

use App\Models\Invoice;
use App\Models\LineItem;
use App\Models\User;

function invoiceFor(User $user): Invoice
{
    return Invoice::factory()->create(['user_id' => $user->id, 'amount' => 0]);
}

test('line item routes require authentication', function () {
    $item = LineItem::factory()->create();

    $this->getJson("/api/v1/invoices/{$item->invoiceId}/line-items")->assertUnauthorized();
    $this->postJson("/api/v1/invoices/{$item->invoiceId}/line-items", [])->assertUnauthorized();
    $this->getJson("/api/v1/line-items/{$item->id}")->assertUnauthorized();
    $this->putJson("/api/v1/line-items/{$item->id}", [])->assertUnauthorized();
    $this->deleteJson("/api/v1/line-items/{$item->id}")->assertUnauthorized();
});

test('an invoice\'s line items are listed under it', function () {
    $user = User::factory()->create();
    $invoice = invoiceFor($user);
    LineItem::factory()->count(2)->create(['user_id' => $user->id, 'invoiceId' => $invoice->id]);
    LineItem::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->getJson("/api/v1/invoices/{$invoice->id}/line-items")
        ->assertOk()->assertJsonCount(2, 'data');
});

test('creating a line item recalculates the invoice amount', function () {
    $user = User::factory()->create();
    $invoice = invoiceFor($user);

    $first = $this->actingAs($user)->postJson("/api/v1/invoices/{$invoice->id}/line-items", [
        'description' => 'Work', 'units' => 'hr', 'quantity' => 2, 'price' => 50,
    ]);
    $first->assertCreated()->assertJsonPath('data.invoiceId', $invoice->id);
    expect($first->json('data.invoiceAmount'))->toEqual(100);
    $first->assertHeader('Location', url('/api/v1/line-items/'.$first->json('data.id')));

    $second = $this->actingAs($user)->postJson("/api/v1/invoices/{$invoice->id}/line-items", [
        'description' => 'Parts', 'quantity' => 1, 'price' => 25.5,
    ]);
    expect($second->json('data.invoiceAmount'))->toEqual(125.5);
    expect((float) $invoice->fresh()->amount)->toBe(125.5);
});

test('a line item cannot be put on another user\'s invoice', function () {
    $user = User::factory()->create();
    $theirs = Invoice::factory()->create();

    $this->actingAs($user)->postJson("/api/v1/invoices/{$theirs->id}/line-items", ['quantity' => 1, 'price' => 5])
        ->assertNotFound();

    expect(LineItem::count())->toBe(0);
});

test('store validates numbers and ignores an invoice id in the body', function () {
    $user = User::factory()->create();
    $invoice = invoiceFor($user);
    $other = invoiceFor($user);

    $this->actingAs($user)->postJson("/api/v1/invoices/{$invoice->id}/line-items", ['quantity' => 'many', 'price' => 'free'])
        ->assertUnprocessable()->assertJsonValidationErrors(['quantity', 'price']);

    $response = $this->actingAs($user)->postJson("/api/v1/invoices/{$invoice->id}/line-items", ['quantity' => 1, 'price' => 5, 'invoiceId' => $other->id]);
    $response->assertCreated()->assertJsonPath('data.invoiceId', $invoice->id);
});

test('show returns one line item and hides other users\'', function () {
    $user = User::factory()->create();
    $mine = LineItem::factory()->create(['user_id' => $user->id, 'description' => 'Mine']);
    $theirs = LineItem::factory()->create();

    $this->actingAs($user)->getJson("/api/v1/line-items/{$mine->id}")->assertOk()->assertJsonPath('data.description', 'Mine');
    $this->actingAs($user)->getJson("/api/v1/line-items/{$theirs->id}")->assertNotFound();
    $this->actingAs($user)->patchJson("/api/v1/line-items/{$theirs->id}", ['quantity' => 99])->assertNotFound();
    $this->actingAs($user)->deleteJson("/api/v1/line-items/{$theirs->id}")->assertNotFound();
    $this->assertModelExists($theirs);
});

test('updating and deleting a line item recalculates the invoice amount', function () {
    $user = User::factory()->create();
    $invoice = invoiceFor($user);
    $a = LineItem::factory()->create(['user_id' => $user->id, 'invoiceId' => $invoice->id, 'quantity' => 2, 'price' => 10]);
    $b = LineItem::factory()->create(['user_id' => $user->id, 'invoiceId' => $invoice->id, 'quantity' => 1, 'price' => 5]);
    $invoice->recalculateAmount();
    expect((float) $invoice->fresh()->amount)->toBe(25.0);

    $update = $this->actingAs($user)->patchJson("/api/v1/line-items/{$a->id}", ['quantity' => 3]);
    $update->assertOk();
    expect($update->json('data.invoiceAmount'))->toEqual(35);
    expect((float) $invoice->fresh()->amount)->toBe(35.0);

    $this->actingAs($user)->deleteJson("/api/v1/line-items/{$b->id}")->assertNoContent();
    expect((float) $invoice->fresh()->amount)->toBe(30.0);

    $this->actingAs($user)->deleteJson("/api/v1/line-items/{$a->id}")->assertNoContent();
    expect((float) $invoice->fresh()->amount)->toBe(0.0);
});
