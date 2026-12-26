<?php

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\LineItem;
use App\Models\User;

test('invoice routes require authentication', function () {
    $invoice = Invoice::factory()->create();

    $this->getJson('/api/v1/invoices')->assertUnauthorized();
    $this->postJson('/api/v1/invoices', [])->assertUnauthorized();
    $this->getJson("/api/v1/invoices/{$invoice->id}")->assertUnauthorized();
    $this->patchJson("/api/v1/invoices/{$invoice->id}", [])->assertUnauthorized();
    $this->deleteJson("/api/v1/invoices/{$invoice->id}")->assertUnauthorized();
    $this->getJson("/api/v1/invoices/{$invoice->id}/pdf")->assertUnauthorized();
    $this->getJson("/api/v1/invoices/{$invoice->id}/line-items")->assertUnauthorized();
});

test('index lists the user\'s invoices newest first with the customer\'s name', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id, 'name' => 'Acme']);
    $older = Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id]);
    $newer = Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id]);
    Invoice::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/invoices');

    $response->assertOk()->assertJsonCount(2, 'data');
    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$newer->id, $older->id]);
    $response->assertJsonPath('data.0.customerName', 'Acme');
});

test('numbers in the response are numbers, not strings', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);
    $invoice = Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id, 'amount' => 12.5]);

    $data = $this->actingAs($user)->getJson("/api/v1/invoices/{$invoice->id}")->json('data');

    expect($data['id'])->toBeInt();
    expect($data['customerId'])->toBeInt();
    expect($data['amount'])->toBeFloat()->toBe(12.5);
});

test('store creates an invoice for one of the user\'s customers', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/invoices', [
        'customerId' => $customer->id,
        'date' => '2026-03-01',
        'note' => 'Net 30',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.customerId', $customer->id)
        ->assertJsonPath('data.emailed', 'N')
        ->assertJsonPath('data.note', 'Net 30');
    $id = $response->json('data.id');
    $response->assertHeader('Location', url("/api/v1/invoices/{$id}"));
    expect(Invoice::find($id)->user_id)->toBe($user->id);
});

test('store cannot attach an invoice to another user\'s customer', function () {
    $user = User::factory()->create();
    $theirs = Customer::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/invoices', ['customerId' => $theirs->id, 'date' => '2026-03-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['customerId']);

    expect(Invoice::count())->toBe(0);
});

test('store validates the date and the amount cannot be set directly', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->postJson('/api/v1/invoices', ['customerId' => $customer->id])
        ->assertUnprocessable()->assertJsonValidationErrors(['date']);

    $response = $this->actingAs($user)->postJson('/api/v1/invoices', ['customerId' => $customer->id, 'date' => '2026-03-01', 'amount' => 5000]);
    $response->assertCreated();
    expect($response->json('data.amount'))->toEqual(0);
});

test('show returns one invoice and hides other users\' invoices', function () {
    $user = User::factory()->create();
    $mine = Invoice::factory()->create(['user_id' => $user->id, 'note' => 'Hello']);
    $theirs = Invoice::factory()->create();

    $this->actingAs($user)->getJson("/api/v1/invoices/{$mine->id}")->assertOk()->assertJsonPath('data.note', 'Hello');
    $this->actingAs($user)->getJson("/api/v1/invoices/{$theirs->id}")->assertNotFound();
    $this->actingAs($user)->putJson("/api/v1/invoices/{$theirs->id}", [])->assertNotFound();
    $this->actingAs($user)->deleteJson("/api/v1/invoices/{$theirs->id}")->assertNotFound();
    $this->actingAs($user)->getJson("/api/v1/invoices/{$theirs->id}/line-items")->assertNotFound();
    $this->actingAs($user)->getJson("/api/v1/invoices/{$theirs->id}/pdf")->assertNotFound();
    $this->assertModelExists($theirs);
});

test('patch marks an invoice emailed, and doing it twice gives the same result', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->create(['user_id' => $user->id, 'emailed' => 'N', 'note' => 'Keep me']);

    foreach ([1, 2] as $_) {
        $this->actingAs($user)->patchJson("/api/v1/invoices/{$invoice->id}", ['emailed' => 'Y'])
            ->assertOk()
            ->assertJsonPath('data.emailed', 'Y')
            ->assertJsonPath('data.note', 'Keep me');
    }

    $this->actingAs($user)->patchJson("/api/v1/invoices/{$invoice->id}", ['emailed' => 'N'])->assertOk()->assertJsonPath('data.emailed', 'N');
    $this->actingAs($user)->patchJson("/api/v1/invoices/{$invoice->id}", ['emailed' => 'maybe'])->assertUnprocessable();
});

test('put needs the whole invoice and can move it to another of the user\'s customers', function () {
    $user = User::factory()->create();
    $a = Customer::factory()->create(['user_id' => $user->id]);
    $b = Customer::factory()->create(['user_id' => $user->id]);
    $invoice = Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $a->id]);

    $this->actingAs($user)->putJson("/api/v1/invoices/{$invoice->id}", ['date' => '2026-04-01'])->assertUnprocessable();
    $this->actingAs($user)->putJson("/api/v1/invoices/{$invoice->id}", ['customerId' => $b->id, 'date' => '2026-04-01'])
        ->assertOk()->assertJsonPath('data.customerId', $b->id);
});

test('deleting an invoice deletes its line items too', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->create(['user_id' => $user->id]);
    $item = LineItem::factory()->create(['user_id' => $user->id, 'invoiceId' => $invoice->id]);
    $otherItem = LineItem::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->deleteJson("/api/v1/invoices/{$invoice->id}")->assertNoContent();

    $this->assertModelMissing($invoice);
    $this->assertModelMissing($item);
    $this->assertModelExists($otherItem);
});

test('an invoice can be fetched as a PDF', function () {
    $user = User::factory()->create();
    $invoice = Invoice::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->get("/api/v1/invoices/{$invoice->id}/pdf");

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
});
