<?php

declare(strict_types=1);

use App\Models\User;

test('creates client and invoice with server-computed integer paise totals and marks paid', function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    $client = $this->withToken($token)->postJson('/api/v1/clients', [
        'name' => 'Acme Corp',
        'email' => 'billing@acme.example',
        'company' => 'Acme Ltd',
    ])->assertCreated();

    $invoice = $this->withToken($token)->postJson('/api/v1/invoices', [
        'client_id' => $client->json('data.id'),
        'invoice_number' => 'INV-2026-001',
        'issued_on' => '2026-12-01',
        'due_on' => '2026-12-15',
        'tax_amount' => 18_000, // ₹180
        'items' => [
            ['description' => 'Design', 'quantity' => 2, 'unit_price_amount' => 50_000],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.subtotal_amount', 100_000)
        ->assertJsonPath('data.tax_amount', 18_000)
        ->assertJsonPath('data.total_amount', 118_000)
        ->assertJsonPath('data.status', 'draft');

    $this->withToken($token)
        ->postJson("/api/v1/invoices/{$invoice->json('data.id')}/mark-paid", [
            'paid_on' => '2026-12-10',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'paid')
        ->assertJsonPath('data.paid_on', '2026-12-10');

    // Cross-user isolation
    $userB = User::factory()->create();
    $tokenB = $userB->createToken('b')->plainTextToken;
    $this->app['auth']->forgetGuards();

    $this->withToken($tokenB)->getJson("/api/v1/invoices/{$invoice->json('data.id')}")->assertNotFound();
    $this->withToken($tokenB)->deleteJson("/api/v1/clients/{$client->json('data.id')}")->assertNotFound();
});
