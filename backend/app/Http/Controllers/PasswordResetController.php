<?php

namespace App\Http\Controllers;

use App\Support\Otp\OtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PasswordResetController
{
    public function reset(Request $request, OtpService $otp): RedirectResponse
    {
        $flow = $request->session()->get('otp_flow');
        $email = is_array($flow) ? (string) ($flow['email'] ?? '') : '';
        $ticket = is_array($flow) && ($flow['purpose'] ?? null) === 'forgot' && ($flow['step'] ?? null) === 'password'
            ? (int) ($flow['ticket'] ?? 0)
            : 0;

        if ($ticket === 0 || $email === '') {
            return $this->invalidFlow($request);
        }

        $data = $request->validate([
            'password' => ['bail', 'required', 'string', 'min:6', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'password.min' => 'Mật khẩu cần ít nhất 6 ký tự.',
            'password.regex' => 'Mật khẩu không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu chưa khớp.',
        ], [
            'password' => 'mật khẩu mới', 'password_confirmation' => 'lại mật khẩu mới',
        ]);

        $updated = DB::transaction(function () use ($otp, $ticket, $email, $data): bool {
            $userId = DB::table('users')->where('email', $email)->where('is_active', true)->lockForUpdate()->value('id');
            if ($userId === null || !$otp->consume($ticket, $email, 'password_reset')) {
                return false;
            }
            DB::table('users')->where('id', $userId)->update(['password_hash' => Hash::make($data['password']), 'must_change_password' => false]);

            return true;
        });

        if (!$updated) {
            return $this->invalidFlow($request);
        }

        $request->session()->forget('otp_flow');
        $request->session()->regenerate();

        return redirect()->route('login')->with('status', 'Đã đặt lại mật khẩu.');
    }

    private function invalidFlow(Request $request): RedirectResponse
    {
        $request->session()->forget('otp_flow');

        return redirect()->route('login')->withErrors(['otp_code' => 'Phiên xác nhận không hợp lệ hoặc đã hết hạn.']);
    }
}
