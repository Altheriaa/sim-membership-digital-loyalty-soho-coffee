<?php

use App\Models\Member;
use App\Models\MemberVoucher;
use App\Models\MenuItem;
use App\Models\PointTransaction;
use App\Models\Voucher;

test('member claims an open voucher with points and owns a fresh active voucher', function () {
    $member = Member::factory()->create(['points_balance' => 500]);
    $voucher = Voucher::factory()->freeItem(MenuItem::factory()->create(['price' => 25000]))->create(['points_cost' => 20]);

    $response = $this->actingAs($member, 'customer')->post(route('customer.rewards.claim', $voucher));

    $response->assertRedirect(route('customer.vouchers.show', MemberVoucher::query()->sole()))
        ->assertSessionHas('status', 'Voucer '.$voucher->name.' berhasil diklaim!');

    $claimed = MemberVoucher::query()->sole();

    expect($claimed->code)->toStartWith('KOP-')
        ->and($claimed->status)->toBe('active')
        ->and($claimed->points_spent)->toBe(20)
        ->and($claimed->expires_at->isFuture())->toBeTrue();

    expect($member->refresh()->points_balance)->toBe(480)
        ->and(PointTransaction::query()->sole()->points)->toBe(-20);
});

test('member cannot claim without enough points', function () {
    $member = Member::factory()->create(['points_balance' => 10]);
    $voucher = Voucher::factory()->create(['points_cost' => 20]);

    $this->actingAs($member, 'customer')
        ->from(route('customer.rewards.index'))
        ->post(route('customer.rewards.claim', $voucher))
        ->assertSessionHasErrors(['claim' => 'Poin Anda tidak mencukupi (dibutuhkan 20 poin, saldo Anda 10 poin).']);

    expect($member->refresh()->points_balance)->toBe(10)
        ->and(MemberVoucher::query()->count())->toBe(0);
});

test('member cannot claim when the quota is gone', function () {
    $member = Member::factory()->create(['points_balance' => 100]);
    $voucher = Voucher::factory()->create(['points_cost' => 20, 'quota' => 0]);

    $this->actingAs($member, 'customer')
        ->post(route('customer.rewards.claim', $voucher))
        ->assertSessionHasErrors(['claim' => 'Kuota voucer ini sudah habis.']);

    expect($member->refresh()->points_balance)->toBe(100);
});

test('member cannot claim a voucher that is switched off', function () {
    $member = Member::factory()->create(['points_balance' => 100]);
    $voucher = Voucher::factory()->inactive()->create(['points_cost' => 20]);

    $this->actingAs($member, 'customer')
        ->post(route('customer.rewards.claim', $voucher))
        ->assertSessionHasErrors(['claim' => 'Promosi voucer ini sedang tidak aktif atau belum dibuka.']);

    expect($member->refresh()->points_balance)->toBe(100);
});

test('member cannot exceed the daily claim limit per voucher and points or quota stay untouched', function () {
    $member = Member::factory()->create(['points_balance' => 500]);
    $otherMember = Member::factory()->create(['points_balance' => 500]);
    $voucher = Voucher::factory()->create(['points_cost' => 20, 'quota' => 10, 'daily_claim_limit' => 2]);
    $otherVoucher = Voucher::factory()->create(['points_cost' => 15, 'daily_claim_limit' => 1]);

    $this->actingAs($member, 'customer')->post(route('customer.rewards.claim', $voucher))->assertRedirect();
    $this->actingAs($member, 'customer')->post(route('customer.rewards.claim', $voucher))->assertRedirect();

    $this->actingAs($member, 'customer')
        ->from(route('customer.rewards.index'))
        ->post(route('customer.rewards.claim', $voucher))
        ->assertSessionHasErrors([
            'claim' => 'Batas klaim harian voucer ini sudah tercapai (maks. 2 kali per hari).',
        ]);

    expect($member->refresh()->points_balance)->toBe(460)
        ->and($voucher->refresh()->quota)->toBe(8)
        ->and(MemberVoucher::query()->where('member_id', $member->id)->where('voucher_id', $voucher->id)->count())->toBe(2);

    $this->actingAs($otherMember, 'customer')->post(route('customer.rewards.claim', $voucher))->assertRedirect();
    $this->actingAs($member, 'customer')->post(route('customer.rewards.claim', $otherVoucher))->assertRedirect();

    expect($otherMember->refresh()->points_balance)->toBe(480)
        ->and($member->refresh()->points_balance)->toBe(445);
});

test('daily claim limit resets on the next calendar day', function () {
    $this->travelTo(now()->startOfDay()->addHours(10));

    $member = Member::factory()->create(['points_balance' => 100]);
    $voucher = Voucher::factory()->create(['points_cost' => 20, 'daily_claim_limit' => 1]);

    $this->actingAs($member, 'customer')->post(route('customer.rewards.claim', $voucher))->assertRedirect();

    $this->actingAs($member, 'customer')
        ->post(route('customer.rewards.claim', $voucher))
        ->assertSessionHasErrors(['claim']);

    $this->travel(1)->days();

    $this->actingAs($member, 'customer')->post(route('customer.rewards.claim', $voucher))->assertRedirect();

    expect($member->refresh()->points_balance)->toBe(60)
        ->and(MemberVoucher::query()->where('member_id', $member->id)->where('voucher_id', $voucher->id)->count())->toBe(2);
});

test('rewards catalog shows daily claim progress and disables the button once the daily limit is reached', function () {
    $member = Member::factory()->create(['points_balance' => 200]);
    $voucher = Voucher::factory()->create(['name' => 'Kopi Susu Gratis', 'points_cost' => 20, 'daily_claim_limit' => 1]);

    $this->actingAs($member, 'customer')
        ->get(route('customer.rewards.index'))
        ->assertOk()
        ->assertSeeText('Batas harian: 0/1 klaim hari ini')
        ->assertSeeText('Tukarkan 20 Poin');

    $this->actingAs($member, 'customer')->post(route('customer.rewards.claim', $voucher))->assertRedirect();

    $this->actingAs($member, 'customer')
        ->get(route('customer.rewards.index'))
        ->assertOk()
        ->assertSeeText('Batas harian: 1/1 klaim hari ini')
        ->assertSeeText('Batas Harian Tercapai (Maks. 1/Hari)');
});
