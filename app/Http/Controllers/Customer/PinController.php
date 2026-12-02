<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\FonnteService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class PinController extends Controller
{
    public function show(): View
    {
        /** @var Member $member */
        $member = Auth::guard('customer')->user();

        return view('customer.pin.show', [
            'member' => $member,
            'hasPin' => $member->hasPin(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Member $member */
        $member = Auth::guard('customer')->user();

        $rules = [
            'pin' => ['required', 'digits:6', 'confirmed'],
        ];

        $messages = [
            'pin.required' => 'PIN Keamanan 6-digit wajib diisi.',
            'pin.digits' => 'PIN Keamanan harus terdiri dari tepat 6 digit angka.',
            'pin.confirmed' => 'Konfirmasi PIN Keamanan tidak cocok.',
        ];

        if ($member->hasPin()) {
            $rules['current_pin'] = ['required', 'digits:6'];
            $messages['current_pin.required'] = 'PIN Keamanan lama wajib diisi.';
            $messages['current_pin.digits'] = 'PIN lama harus berupa 6 digit angka.';
        }

        $request->validate($rules, $messages);

        $rateKey = 'pin-update:'.$member->id;

        if ($member->hasPin()) {
            if (RateLimiter::tooManyAttempts($rateKey, 5)) {
                $seconds = RateLimiter::availableIn($rateKey);

                return back()->withErrors([
                    'current_pin' => "Terlalu banyak percobaan PIN lama salah. Tunggu {$seconds} detik lalu coba lagi.",
                ]);
            }

            if (! $member->verifyPin($request->input('current_pin'))) {
                RateLimiter::hit($rateKey, 60);

                return back()->withErrors([
                    'current_pin' => 'PIN Keamanan lama yang Anda masukkan salah.',
                ]);
            }

            RateLimiter::clear($rateKey);
        }

        $member->setPin($request->input('pin'));

        return redirect()->route('customer.pin.show')->with('status', 'PIN Keamanan 6-digit berhasil disimpan.');
    }

    public function requestReset(FonnteService $fonnteService): RedirectResponse
    {
        /** @var Member $member */
        $member = Auth::guard('customer')->user();

        if (
            session()->has('reset_pin_otp')
            && Carbon::now()->timestamp < (int) session('reset_pin_resend_at', 0)
        ) {
            return redirect()->route('customer.pin.reset.form')
                ->with('status', 'Kode OTP reset baru saja dikirim. Periksa WhatsApp Anda.');
        }

        $cooldownKey = $this->resetCooldownKey($member->id);
        $cooldownUntil = (int) Cache::get($cooldownKey, 0);

        if (Carbon::now()->timestamp < $cooldownUntil) {
            $secondsLeft = $cooldownUntil - Carbon::now()->timestamp;

            return back()->withErrors([
                'error' => "Mohon tunggu {$secondsLeft} detik lagi sebelum meminta kode OTP reset baru.",
            ]);
        }

        $otp = (string) random_int(1000, 9999);
        $expiresAt = Carbon::now()->addMinutes(5);

        try {
            $fonnteService->sendOTP(
                $member->phone,
                $otp,
                "Kode OTP reset PIN Keamanan SOHO Coffee Anda adalah *{$otp}*. Jangan bagikan kode ini kepada siapapun demi keamanan akun Anda."
            );
        } catch (\Throwable $e) {
            Log::error('Fonnte reset PIN OTP failed: '.$e->getMessage(), [
                'phone' => $member->phone,
                'exception' => $e,
            ]);

            return back()->withErrors([
                'error' => 'Gagal mengirim OTP WhatsApp saat ini. Silakan coba beberapa saat lagi.',
            ]);
        }

        $resendAt = Carbon::now()->addSeconds(60)->timestamp;
        Cache::put($cooldownKey, $resendAt, 60);

        session([
            'reset_pin_otp' => $otp,
            'reset_pin_expires' => $expiresAt->timestamp,
            'reset_pin_attempts' => 0,
            'reset_pin_resend_at' => $resendAt,
        ]);

        return redirect()->route('customer.pin.reset.form');
    }

    public function showResetForm(): View|RedirectResponse
    {
        if (! session()->has('reset_pin_otp')) {
            return redirect()->route('customer.pin.show');
        }

        /** @var Member $member */
        $member = Auth::guard('customer')->user();

        return view('customer.pin.reset', [
            'member' => $member,
        ]);
    }

    public function processReset(Request $request): RedirectResponse
    {
        /** @var Member $member */
        $member = Auth::guard('customer')->user();

        $request->validate([
            'otp' => ['required', 'string', 'size:4'],
            'pin' => ['required', 'digits:6', 'confirmed'],
        ], [
            'otp.required' => 'Kode OTP WhatsApp wajib diisi.',
            'otp.size' => 'Kode OTP harus 4 digit.',
            'pin.required' => 'PIN Keamanan baru wajib diisi.',
            'pin.digits' => 'PIN baru harus 6 digit angka.',
            'pin.confirmed' => 'Konfirmasi PIN baru tidak sesuai.',
        ]);

        $storedCode = session('reset_pin_otp');
        $expires = session('reset_pin_expires');

        if (! $storedCode || ! $expires || Carbon::now()->timestamp > $expires) {
            session()->forget(['reset_pin_otp', 'reset_pin_expires', 'reset_pin_attempts', 'reset_pin_resend_at']);

            return redirect()->route('customer.pin.show')->withErrors([
                'error' => 'Sesi OTP reset telah kedaluwarsa. Silakan ajukan reset kembali.',
            ]);
        }

        $attempts = (int) session('reset_pin_attempts', 0);

        if ($request->input('otp') !== $storedCode) {
            $attempts++;

            if ($attempts >= 5) {
                session()->forget(['reset_pin_otp', 'reset_pin_expires', 'reset_pin_attempts', 'reset_pin_resend_at']);

                return redirect()->route('customer.pin.show')->withErrors([
                    'error' => 'Terlalu banyak percobaan salah. Silakan ajukan reset PIN kembali.',
                ]);
            }

            session(['reset_pin_attempts' => $attempts]);

            $attemptsLeft = 5 - $attempts;

            return back()->withErrors([
                'otp' => "Kode OTP verifikasi salah. Sisa percobaan: {$attemptsLeft} kali.",
            ]);
        }

        $member->setPin($request->input('pin'));
        RateLimiter::clear('pin-update:'.$member->id);
        Cache::forget($this->resetCooldownKey($member->id));
        session()->forget(['reset_pin_otp', 'reset_pin_expires', 'reset_pin_attempts', 'reset_pin_resend_at']);

        return redirect()->route('customer.pin.show')->with('status', 'PIN Keamanan berhasil direset dan diperbarui.');
    }

    private function resetCooldownKey(int $memberId): string
    {
        return 'customer-pin-reset-cooldown:'.$memberId;
    }
}
