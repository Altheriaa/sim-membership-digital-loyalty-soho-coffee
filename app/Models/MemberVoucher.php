<?php

namespace App\Models;

use App\Support\Rupiah;
use App\VoucherType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'member_id',
    'voucher_id',
    'voucher_name',
    'voucher_type',
    'voucher_discount_amount',
    'voucher_menu_item_id',
    'voucher_menu_item_name',
    'voucher_menu_item_price',
    'code',
    'status',
    'points_spent',
    'expires_at',
    'used_at',
    'order_id',
])]
class MemberVoucher extends Model
{
    /** @use HasFactory<MemberVoucherFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'voucher_type' => VoucherType::class,
            'voucher_discount_amount' => 'integer',
            'voucher_menu_item_id' => 'integer',
            'voucher_menu_item_price' => 'integer',
            'points_spent' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return BelongsTo<Voucher, $this>
     */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active')->where('expires_at', '>', now());
    }

    /**
     * Limit to vouchers claimed within the current calendar day.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCreatedToday(Builder $query): void
    {
        $now = Carbon::now();

        $query->whereBetween('created_at', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]);
    }

    public function isExpired(): bool
    {
        return $this->status === 'active' && $this->expires_at->isPast();
    }

    /**
     * A voucher the cashier can accept right now: active status and not expired.
     */
    public function isRedeemable(): bool
    {
        return $this->status === 'active' && $this->expires_at->isFuture();
    }

    public function statusLabel(): string
    {
        if ($this->status === 'used') {
            return 'Sudah Digunakan';
        }

        if ($this->isExpired()) {
            return 'Kedaluwarsa';
        }

        return 'Siap Digunakan';
    }

    public function remainingTime(): string
    {
        if ($this->expires_at->isPast()) {
            return 'Berakhir';
        }

        $now = Carbon::now();
        $diffDays = (int) $now->diffInDays($this->expires_at);

        if ($diffDays > 0) {
            return "{$diffDays} hari lagi";
        }

        $diffHours = (int) $now->diffInHours($this->expires_at);
        if ($diffHours > 0) {
            return "{$diffHours} jam lagi";
        }

        $diffMinutes = (int) $now->diffInMinutes($this->expires_at);

        return "{$diffMinutes} menit lagi";
    }

    public function resolvedName(): string
    {
        return $this->voucher_name ?? $this->voucher?->name ?? 'Voucer';
    }

    public function resolvedType(): VoucherType
    {
        return $this->voucher_type ?? $this->voucher?->type ?? VoucherType::DiscountAmount;
    }

    public function resolvedMenuItemId(): ?int
    {
        return $this->voucher_type !== null
            ? $this->voucher_menu_item_id
            : $this->voucher?->menu_item_id;
    }

    public function resolvedMenuItemName(): ?string
    {
        return $this->voucher_type !== null
            ? $this->voucher_menu_item_name
            : $this->voucher?->menuItem?->name;
    }

    public function resolvedBenefitAmount(): int
    {
        if ($this->voucher_type !== null) {
            return (int) match ($this->voucher_type) {
                VoucherType::FreeItem => $this->voucher_menu_item_price ?? $this->voucher?->menuItem?->price ?? 0,
                VoucherType::DiscountAmount => $this->voucher_discount_amount ?? 0,
            };
        }

        return $this->voucher?->benefitAmount() ?? 0;
    }

    public function resolvedBenefitLabel(): string
    {
        return match ($this->resolvedType()) {
            VoucherType::FreeItem => 'Gratis: '.($this->resolvedMenuItemName() ?? 'Menu hadiah'),
            VoucherType::DiscountAmount => 'Diskon '.Rupiah::format($this->resolvedBenefitAmount()),
        };
    }

    public static function generateCode(): string
    {
        do {
            $code = 'KOP-'.strtoupper(Str::random(6));
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }
}
