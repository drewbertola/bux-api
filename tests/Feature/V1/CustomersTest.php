<?php

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;

test('customer routes require authentication and answer with JSON', function () {
    $customer = Customer::factory()->create();

    $this->getJson('/api/v1/customers')->assertUnauthorized()->assertJsonStructure(['message']);
    $this->postJson('/api/v1/customers', [])->assertUnauthorized();
    $this->getJson("/api/v1/customers/{$customer->id}")->assertUnauthorized();
    $this->putJson("/api/v1/customers/{$customer->id}", [])->assertUnauthorized();
    $this->deleteJson("/api/v1/customers/{$customer->id}")->assertUnauthorized();
    $this->getJson("/api/v1/customers/{$customer->id}/statement")->assertUnauthorized();
});

test('index lists the user\'s customers with balance and last invoice, and nobody else\'s', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);
    $invoice = Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id, 'amount' => 100, 'date' => '2026-02-01']);
    Payment::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id, 'amount' => 30]);
    Customer::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/customers');

    $response->assertOk()->assertJsonCount(1, 'data');
    $response->assertJsonPath('data.0.id', $customer->id);
    $response->assertJsonPath('data.0.lastInvId', $invoice->id);
    $response->assertJsonPath('data.0.lastInvDate', '2026-02-01');
    expect($response->json('data.0.balance'))->toEqual(-70);
});

test('store creates a customer for the signed-in user and answers 201 with its location', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/customers', ['name' => 'Acme', 'billingEmail' => 'ap@acme.test']);

    $response->assertCreated()->assertJsonPath('data.name', 'Acme');
    $id = $response->json('data.id');
    $response->assertHeader('Location', url("/api/v1/customers/{$id}"));
    expect(Customer::find($id)->user_id)->toBe($user->id);
});

test('store ignores a user_id or id sent in the body', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/customers', ['name' => 'Acme', 'user_id' => $other->id, 'id' => 999]);

    $response->assertCreated();
    expect(Customer::find($response->json('data.id'))->user_id)->toBe($user->id);
    expect($response->json('data.id'))->not->toBe(999);
});

test('store rejects invalid data with 422 and field errors', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/customers', ['name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->actingAs($user)->postJson('/api/v1/customers', ['name' => str_repeat('x', 65)])
        ->assertUnprocessable();
});

test('show returns one customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id, 'name' => 'Acme']);

    $this->actingAs($user)->getJson("/api/v1/customers/{$customer->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $customer->id)
        ->assertJsonPath('data.name', 'Acme');
});

test('another user\'s customer is a plain 404 for every verb', function () {
    $user = User::factory()->create();
    $theirs = Customer::factory()->create();

    $this->actingAs($user)->getJson("/api/v1/customers/{$theirs->id}")->assertNotFound()->assertExactJson(['message' => 'Not found.']);
    $this->actingAs($user)->putJson("/api/v1/customers/{$theirs->id}", ['name' => 'Mine now'])->assertNotFound();
    $this->actingAs($user)->patchJson("/api/v1/customers/{$theirs->id}", ['name' => 'Mine now'])->assertNotFound();
    $this->actingAs($user)->deleteJson("/api/v1/customers/{$theirs->id}")->assertNotFound();
    $this->actingAs($user)->getJson("/api/v1/customers/{$theirs->id}/statement")->assertNotFound();
    $this->actingAs($user)->getJson("/api/v1/customers/{$theirs->id}/invoices")->assertNotFound();

    expect($theirs->fresh()->name)->not->toBe('Mine now');
});

test('a customer that does not exist is a 404', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/customers/999999')->assertNotFound();
});

test('put replaces the customer\'s fields', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id, 'name' => 'Old']);

    $this->actingAs($user)->putJson("/api/v1/customers/{$customer->id}", ['name' => 'New', 'archive' => 'Y'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New')
        ->assertJsonPath('data.archive', 'Y');

    $this->actingAs($user)->putJson("/api/v1/customers/{$customer->id}", [])->assertUnprocessable();
});

test('patch changes only the fields sent', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id, 'name' => 'Keep', 'billingEmail' => 'old@x.test']);

    $this->actingAs($user)->patchJson("/api/v1/customers/{$customer->id}", ['billingEmail' => 'new@x.test'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Keep')
        ->assertJsonPath('data.billingEmail', 'new@x.test');

    $this->actingAs($user)->patchJson("/api/v1/customers/{$customer->id}", ['archive' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['archive']);
});

test('a customer without history can be deleted', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->deleteJson("/api/v1/customers/{$customer->id}")->assertNoContent();

    $this->assertModelMissing($customer);
});

test('a customer with invoices or payments cannot be deleted', function () {
    $user = User::factory()->create();
    $withInvoice = Customer::factory()->create(['user_id' => $user->id]);
    Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $withInvoice->id]);
    $withPayment = Customer::factory()->create(['user_id' => $user->id]);
    Payment::factory()->create(['user_id' => $user->id, 'customerId' => $withPayment->id]);

    $this->actingAs($user)->deleteJson("/api/v1/customers/{$withInvoice->id}")
        ->assertStatus(409)
        ->assertJsonPath('message', 'This customer has invoices or payments. Archive the customer instead of deleting it.');
    $this->actingAs($user)->deleteJson("/api/v1/customers/{$withPayment->id}")->assertStatus(409);

    $this->assertModelExists($withInvoice);
    $this->assertModelExists($withPayment);
});

test('statement lists invoices and payments by date with a running balance and totals', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);
    Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id, 'amount' => 100, 'date' => '2026-01-01']);
    Payment::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id, 'amount' => 40, 'date' => '2026-01-05']);
    Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id, 'amount' => 25, 'date' => '2026-01-10']);
    Invoice::factory()->create(['user_id' => $user->id, 'amount' => 999]);

    $response = $this->actingAs($user)->getJson("/api/v1/customers/{$customer->id}/statement");

    $response->assertOk()->assertJsonPath('data.customer.id', $customer->id);
    expect(collect($response->json('data.transactions'))->pluck('type')->all())->toBe(['Invoice', 'Payment', 'Invoice']);
    expect(collect($response->json('data.transactions'))->pluck('balance')->all())->toEqual([-100, -60, -85]);
    expect($response->json('data.invoiceTotal'))->toEqual(-125);
    expect($response->json('data.paymentTotal'))->toEqual(40);
});

test('a customer\'s invoices and payments are listed newest first under the customer', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);
    $older = Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id]);
    $newer = Invoice::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id]);
    Invoice::factory()->create(['user_id' => $user->id]);
    $payment = Payment::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id]);
    Payment::factory()->create(['user_id' => $user->id]);

    $invoices = $this->actingAs($user)->getJson("/api/v1/customers/{$customer->id}/invoices");
    $invoices->assertOk();
    expect(collect($invoices->json('data'))->pluck('id')->all())->toBe([$newer->id, $older->id]);

    $payments = $this->actingAs($user)->getJson("/api/v1/customers/{$customer->id}/payments");
    $payments->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $payment->id);
});
