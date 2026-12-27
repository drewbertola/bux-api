<?php

use App\Models\Customer;
use App\Models\User;

test('completions list the user\'s customers and the payment methods', function () {
    $user = User::factory()->create();
    Customer::factory()->create(['user_id' => $user->id, 'name' => 'Zed']);
    Customer::factory()->create(['user_id' => $user->id, 'name' => 'Abe']);
    Customer::factory()->create();

    $response = $this->actingAs($user)->getJson('/api/v1/completions');

    $response->assertOk();
    expect(collect($response->json('data.customerNames'))->pluck('label')->all())->toBe(['Abe', 'Zed']);
    expect(collect($response->json('data.methods'))->pluck('value')->all())->toBe(['Cash', 'Card', 'Check', 'Transfer']);
});

test('completions require authentication', function () {
    $this->getJson('/api/v1/completions')->assertUnauthorized();
});

test('the original endpoints still work and are marked deprecated', function () {
    $user = User::factory()->create();
    Customer::factory()->create(['user_id' => $user->id]);

    $response = $this->actingAs($user)->getJson('/api/customer/tabledata');

    $response->assertOk()->assertJsonPath('status', 'success');
    $response->assertHeader('Deprecation', 'true');
    expect($response->headers->get('Link'))->toContain('/api/v1');
});

test('v1 endpoints are not marked deprecated', function () {
    $response = $this->actingAs(User::factory()->create())->getJson('/api/v1/customers');

    expect($response->headers->has('Deprecation'))->toBeFalse();
});

test('an unknown v1 path is a JSON 404', function () {
    $this->actingAs(User::factory()->create())->getJson('/api/v1/nothing-here')->assertNotFound()->assertJsonStructure(['message']);
});

test('the wrong verb on a v1 path is a 405', function () {
    $user = User::factory()->create();
    $customer = Customer::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->postJson("/api/v1/customers/{$customer->id}", [])->assertStatus(405);
});

it('returns 401 JSON for a guest even without an Accept header', function () {
    $this->get('/api/v1/customers')->assertUnauthorized()->assertJson(['message' => 'Unauthenticated.']);
});
