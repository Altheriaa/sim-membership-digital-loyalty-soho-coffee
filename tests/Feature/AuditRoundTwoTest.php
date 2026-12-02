<?php

use App\Models\LoyaltySetting;
use App\Models\Member;
use App\Models\MemberVoucher;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Tier;
use App\Models\User;
use App\Models\Voucher;
use App\Services\FonnteService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

test('member model hides security pin hash and escapes sql wildcards in search', function () {
    $member = Member::factory()->create(['name' => 'Budi Santoso', 'phone' => '6281234567890']);
    $member->setPin('123456');
    $member->refresh();

    expect($member->toArray())->not->toHaveKey('security_pin');

    Member::factory()->create(['name' => '100% Kopi', 'phone' => '6281299998888']);

    $matches = Member::query()->matching('100%')->get();
    expect($matches)->toHaveCount(1)
        ->and($matches->first()->name)->toBe('100% Kopi');
});

test('public phone lookup is rate limited and otp cooldown persists across sessions without leaking internal errors', function () {
    Member::factory()->create(['phone' => '6281234567890']);

    for ($i = 0; $i < 10; $i++) {
        $this->getJson(route('customer.check-phone', ['phone' => '081234567890']))
            ->assertOk();
    }

    $this->getJson(route('customer.check-phone', ['phone' => '081234567890']))
        ->assertTooManyRequests();

    $this->post(route('customer.send-otp'), ['phone' => '081234567890'])
        ->assertRedirect(route('customer.otp'));

    // Simulate a fresh browser/incognito session without cookies trying to spam the same number.
    session()->flush();

    $this->from(route('customer.login'))
        ->post(route('customer.send-otp'), ['phone' => '081234567890'])
        ->assertRedirect(route('customer.login'))
        ->assertSessionHasErrors('phone');

    // Pin reset cooldown and safe error message when Fonnte fails.
    $member = Member::factory()->create(['phone' => '6281234000999']);
    $member->setPin('123456');

    $this->actingAs($member, 'customer')
        ->post(route('customer.pin.reset.request'))
        ->assertRedirect(route('customer.pin.reset.form'));

    $firstResetCode = session('reset_pin_otp');

    $this->post(route('customer.pin.reset.request'))
        ->assertRedirect(route('customer.pin.reset.form'))
        ->assertSessionHas('status');

    expect(session('reset_pin_otp'))->toBe($firstResetCode);

    Cache::flush();
    session()->forget(['reset_pin_otp', 'reset_pin_expires', 'reset_pin_attempts', 'reset_pin_resend_at']);

    $this->mock(FonnteService::class, function ($mock): void {
        $mock->shouldReceive('sendOTP')
            ->once()
            ->andThrow(new RuntimeException('SECRET_INTERNAL_FONNTE_TOKEN_ERROR'));
    });

    $this->from(route('customer.pin.show'))
        ->post(route('customer.pin.reset.request'))
        ->assertRedirect(route('customer.pin.show'))
        ->assertSessionHasErrors(['error' => 'Gagal mengirim OTP WhatsApp saat ini. Silakan coba beberapa saat lagi.']);
});

test('database seeder never creates default dev staff accounts or overwrites existing data in production', function () {
    $originalEnv = app()->environment();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        Tier::factory()->base()->create(['name' => 'Custom Base', 'multiplier' => 1.00]);
        $category = MenuCategory::factory()->create(['name' => 'Custom Coffee']);
        MenuItem::factory()->for($category, 'category')->create(['name' => 'House Blend', 'price' => 35000]);

        (new DatabaseSeeder)->run();

        expect(User::query()->whereIn('email', ['owner@example.com', 'admin@example.com', 'kasir@example.com'])->count())->toBe(0)
            ->and(Tier::query()->pluck('name')->all())->toBe(['Custom Base'])
            ->and(MenuCategory::query()->pluck('name')->all())->toBe(['Custom Coffee']);
    } finally {
        app()->detectEnvironment(fn (): string => $originalEnv);
    }
});

test('claimed voucher keeps its snapshotted value and free item even if admin edits the master template later', function () {
    LoyaltySetting::current()->update([
        'spend_per_point' => 10000,
        'point_value' => 1000,
        'tax_percent' => 0,
    ]);

    $admin = User::factory()->admin()->create();
    $cashier = User::factory()->cashier()->create();
    $member = Member::factory()->create(['points_balance' => 100]);
    $member->setPin('123456');

    $kopi = MenuItem::factory()->create(['name' => 'Kopi Susu', 'price' => 25000]);
    $roti = MenuItem::factory()->create(['name' => 'Roti Bakar', 'price' => 22000]);
    $voucher = Voucher::factory()->create([
        'name' => 'Potongan 20 Ribu',
        'discount_amount' => 20000,
        'points_cost' => 15,
        'quota' => 1,
    ]);

    $this->actingAs($member, 'customer')
        ->post(route('customer.rewards.claim', $voucher))
        ->assertRedirect();

    $claimed = MemberVoucher::query()->sole();
    expect($voucher->fresh()->quota)->toBe(0);

    // Admin edits the sold-out voucher (keeping quota = 0) and mutates its reward amount and type.
    $this->actingAs($admin)
        ->put(route('admin.vouchers.update', $voucher), [
            'name' => 'Promo Diubah Jadi 5 Ribu',
            'type' => 'discount_amount',
            'discount_amount' => 5000,
            'points_cost' => 5,
            'quota' => 0,
            'valid_days' => 14,
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.vouchers.index'));

    // Dashboard openVouchers excludes quota = 0 vouchers.
    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewHas('openVouchers', 0);

    // Customer wallet still shows the original snapshotted reward name and value.
    $this->actingAs($member, 'customer')
        ->get(route('customer.vouchers.show', $claimed))
        ->assertOk()
        ->assertSeeText('Potongan 20 Ribu')
        ->assertSeeText('Rp 20.000');

    // POS lookup & checkout apply the original Rp 20.000 snapshot, NOT the edited Rp 5.000!
    $this->actingAs($cashier);

    $this->getJson(route('pos.vouchers.lookup', ['code' => $claimed->code, 'member_id' => $member->id]))
        ->assertOk()
        ->assertJsonPath('voucher.name', 'Potongan 20 Ribu')
        ->assertJsonPath('voucher.amount', 20000);

    $this->postJson(route('pos.orders.store'), [
        'items' => [['id' => $kopi->id, 'quantity' => 1]],
        'member_id' => $member->id,
        'voucher_id' => $claimed->id,
        'voucher_pin' => '123456',
        'payment_method' => 'cash',
        'cash_received' => 5000,
    ])->assertCreated();

    $order = Order::query()->sole();
    expect($order->discount_amount)->toBe(20000)
        ->and($order->total)->toBe(5000);

    // Ensure Rp 0 cash checkout works cleanly when points cover 100% of subtotal.
    $member->update(['points_balance' => 50]);
    $this->postJson(route('pos.orders.store'), [
        'items' => [['id' => $roti->id, 'quantity' => 1]],
        'member_id' => $member->id,
        'points_to_redeem' => 22,
        'voucher_pin' => '123456',
        'payment_method' => 'cash',
        'cash_received' => 0,
    ])->assertCreated();

    expect(Order::query()->latest('id')->first()->total)->toBe(0);
});

test('pos redemption reports missing member pin cleanly without hitting pin rate limit', function () {
    $cashier = User::factory()->cashier()->create();
    $member = Member::factory()->create(['points_balance' => 50]);
    $item = MenuItem::factory()->create(['price' => 20000]);

    $this->actingAs($cashier);

    $this->postJson(route('pos.orders.store'), [
        'items' => [['id' => $item->id, 'quantity' => 1]],
        'member_id' => $member->id,
        'points_to_redeem' => 5,
        'voucher_pin' => '123456',
        'payment_method' => 'non_cash',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.voucher_pin.0', 'Member ini belum membuat PIN Keamanan. Minta member membuat PIN di menu PIN aplikasinya.');

    expect(RateLimiter::attempts('pos-member-pin:'.$cashier->id.':'.$member->id))->toBe(0);
});

test('deleted menu items stay separate in report best sellers and cashier reports and receipts are scoped to own sales', function () {
    $admin = User::factory()->admin()->create();
    $owner = User::factory()->owner()->create();
    $cashierA = User::factory()->cashier()->create(['name' => 'Kasir Alpha']);
    $cashierB = User::factory()->cashier()->create(['name' => 'Kasir Beta']);
    $member = Member::factory()->create(['name' => 'Pelanggan Setia']);

    $itemA = MenuItem::factory()->create(['name' => 'Es Kopi Pandan', 'price' => 25000]);
    $itemB = MenuItem::factory()->create(['name' => 'Croissant Keju', 'price' => 30000]);

    $this->actingAs($cashierA)->postJson(route('pos.orders.store'), [
        'items' => [['id' => $itemA->id, 'quantity' => 2]],
        'member_id' => $member->id,
        'payment_method' => 'non_cash',
    ])->assertCreated();

    $orderA = Order::query()->latest('id')->first();

    $this->actingAs($cashierB)->postJson(route('pos.orders.store'), [
        'items' => [['id' => $itemB->id, 'quantity' => 3]],
        'member_id' => $member->id,
        'payment_method' => 'non_cash',
    ])->assertCreated();

    $orderB = Order::query()->latest('id')->first();

    // Delete both menu items so order_items.menu_item_id becomes NULL.
    $itemA->delete();
    $itemB->delete();

    // Admin sees both deleted items as two distinct best-seller rows and member link works.
    $adminReport = $this->actingAs($admin)->get(route('admin.reports.index'));
    $adminReport->assertOk()
        ->assertSee('href="'.route('admin.members.show', $member).'"', false);

    $bestSellers = $adminReport->viewData('bestSellers');
    expect($bestSellers)->toHaveCount(2)
        ->and($bestSellers->pluck('fallback_name')->sort()->values()->all())->toBe(['Croissant Keju', 'Es Kopi Pandan']);

    // Owner sees full report without admin-only member profile links.
    $this->actingAs($owner)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertSeeText($orderA->number)
        ->assertSeeText($orderB->number)
        ->assertDontSee('href="'.route('admin.members.show', $member).'"', false);

    // Cashier A only sees Cashier A's own order and cannot open Cashier B's receipt.
    $this->actingAs($cashierA)
        ->get(route('admin.reports.index'))
        ->assertOk()
        ->assertSeeText($orderA->number)
        ->assertDontSeeText($orderB->number)
        ->assertDontSee('href="'.route('admin.members.show', $member).'"', false);

    $this->actingAs($cashierA)
        ->get(route('pos.orders.show', $orderA))
        ->assertOk();

    $this->actingAs($cashierA)
        ->get(route('pos.orders.show', $orderB))
        ->assertForbidden();
});

test('dashboard retention excludes voided orders and member detail and customer dashboard flag voided transactions', function () {
    $admin = User::factory()->admin()->create();
    $member = Member::factory()->create();

    Order::factory()->create([
        'member_id' => $member->id,
        'voided_at' => now(),
        'voided_by' => $admin->id,
        'void_reason' => 'Salah input',
    ]);
    Order::factory()->create([
        'member_id' => $member->id,
        'voided_at' => now(),
        'voided_by' => $admin->id,
        'void_reason' => 'Double transaksi',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewHas('metrics', fn (array $metrics): bool => $metrics['retention']['value'] === '0%'
            && $metrics['retention']['detail'] === 'Belum ada transaksi member');

    $this->actingAs($admin)
        ->get(route('admin.members.show', $member))
        ->assertOk()
        ->assertSeeText('Dibatalkan')
        ->assertSeeText('Salah input');

    $this->actingAs($member, 'customer')
        ->get(route('customer.dashboard'))
        ->assertOk()
        ->assertSeeText('Dibatalkan')
        ->assertSeeText('Poin dibatalkan');
});

test('public home and guide pages pass all available items beyond three per category', function () {
    $category = MenuCategory::factory()->create(['name' => 'Makanan']);

    foreach (['Ayam Geprek', 'Ayam Penyet', 'Chicken Crispy', 'Roti Bakar'] as $name) {
        MenuItem::factory()->for($category, 'category')->create(['name' => $name, 'price' => 22000]);
    }

    $this->get(route('home'))
        ->assertOk()
        ->assertSeeText('Roti Bakar')
        ->assertSeeText('Makanan (4)')
        ->assertSeeText('Lihat semua menu (4 menu)');

    $this->get(route('guide'))
        ->assertOk()
        ->assertSeeText('Roti Bakar')
        ->assertSeeText('setelah potongan voucer dan tukar poin');
});
