<?php

use App\Models\Customer;
use App\Models\Payment;
use App\Models\User;

test('payment routes require authentication', function () {
    $payment = Payment::factory()->create();

    $this->getJson('/api/v1/payments')->assertUnauthorized();
    $this->postJson('/api/v1/payments', [])->assertUnauthorized();
    $this->getJson("/api/v1/payments/{$payment->id}")->assertUnauthorized();
    $this->putJson("/api/v1/payments/{$payment->id}", [])->assertUnauthorized();
    $this->deleteJson("/api/v1/payments/{$payment->id}")->assertUnauthorized();
});

test('index lists the user\'s payments newest first', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id, 'name' => 'Acme']);
    $older = Payment::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id]);
    $newer = Payment::factory()->create(['user_id' => $user->id, 'customerId' => $customer->id]);
    Payment::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/payments');

    $response->assertOk()->assertJsonCount(2, 'data');
    expect(collect($response->json('data'))->pluck('id')->all())->toBe([$newer->id, $older->id]);
    $response->assertJsonPath('data.0.customerName', 'Acme');
    expect($response->json('data.0.amount'))->toBeFloat();
});

test('store records a payment for one of the user\'s customers', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->postJson('/api/v1/payments', [
        'customerId' => $customer->id,
        'amount' => 42.5,
        'date' => '2026-03-05',
        'method' => 'Check',
        'number' => '1001',
    ]);

    $response->assertCreated()->assertJsonPath('data.method', 'Check')->assertJsonPath('data.number', '1001');
    expect($response->json('data.amount'))->toBe(42.5);
    $id = $response->json('data.id');
    $response->assertHeader('Location', url("/api/v1/payments/{$id}"));
    expect(Payment::find($id)->user_id)->toBe($user->id);
});

test('store rejects bad data and other users\' customers', function () {
    $user = User::factory()->create();
    $mine = Customer::factory()->create(['user_id' => $user->id]);
    $theirs = Customer::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/payments', ['customerId' => $mine->id, 'date' => '2026-03-05', 'method' => 'Bitcoin'])
        ->assertUnprocessable()->assertJsonValidationErrors(['method']);
    $this->actingAs($user)->postJson('/api/v1/payments', ['customerId' => $mine->id, 'amount' => 'lots', 'date' => '2026-03-05'])
        ->assertUnprocessable()->assertJsonValidationErrors(['amount']);
    $this->actingAs($user)->postJson('/api/v1/payments', ['customerId' => $theirs->id, 'date' => '2026-03-05'])
        ->assertUnprocessable()->assertJsonValidationErrors(['customerId']);

    expect(Payment::count())->toBe(0);
});

test('show, update and delete work on the user\'s own payment only', function () {
    $user = User::factory()->create();
    $mine = Payment::factory()->create(['user_id' => $user->id, 'amount' => 10, 'method' => 'Cash']);
    $theirs = Payment::factory()->create();

    $this->actingAs($user)->getJson("/api/v1/payments/{$mine->id}")->assertOk()->assertJsonPath('data.method', 'Cash');
    $this->actingAs($user)->patchJson("/api/v1/payments/{$mine->id}", ['method' => 'Card'])->assertOk()->assertJsonPath('data.method', 'Card');

    $this->actingAs($user)->getJson("/api/v1/payments/{$theirs->id}")->assertNotFound();
    $this->actingAs($user)->patchJson("/api/v1/payments/{$theirs->id}", ['method' => 'Card'])->assertNotFound();
    $this->actingAs($user)->deleteJson("/api/v1/payments/{$theirs->id}")->assertNotFound();
    $this->assertModelExists($theirs);

    $this->actingAs($user)->deleteJson("/api/v1/payments/{$mine->id}")->assertNoContent();
    $this->assertModelMissing($mine);
});
