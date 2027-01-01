<?php

namespace App\Http\Controllers;

use App\Support\Otp\OtpMailer;
use App\Support\Otp\OtpService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class OtpFlowController
{
    private const PURPOSE_MAP = [
        'register' => 'register',
        'forgot' => 'password_reset',
        'password' => 'password_change',
    ];

    public function openForgot(Request $request): RedirectResponse
    {
        $request->session()->put('otp_flow', [
            'purpose' => 'forgot',
            'email' => null,
            'step' => 'email',
            'ticket' => null,
        ]);

        return redirect()->route('login');
    }

    public function sendForgot(Request $request, OtpService $otp): RedirectResponse
    {
        $normalized = strtolower(trim((string) $request->input('email', '')));
        $request->merge(['email' => $normalized]);
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'max:254', 'email:rfc,filter'],
        ], [
            'email.required' => 'Nhập Gmail cần đặt lại mật khẩu.',
            'email.max' => 'Gmail tối đa 254 ký tự.',
            'email.email' => 'Gmail không đúng định dạng.',
        ]);

        if ($validator->fails()) {
            $request->session()->put('otp_flow', [
                'purpose' => 'forgot',
                'email' => null,
                'step' => 'email',
                'ticket' => null,
            ]);

            return redirect()->route('login')->withErrors($validator)->withInput();
        }

        $activeUser = DB::table('users')
            ->where('email', $normalized)
            ->where('is_active', true)
            ->exists();

        if ($activeUser) {
            $code = $otp->issue($normalized, 'password_reset');
            if ($code !== null) {
                OtpMailer::dispatchAfterResponse($normalized, $code, 'password_reset');
            }
        }

        $request->session()->put('otp_flow', [
            'purpose' => 'forgot',
            'email' => $normalized,
            'step' => 'code',
            'ticket' => null,
        ]);

        return redirect()->route('login')->with('otp_status', 'Nếu Gmail hợp lệ thì mã xác nhận đã được gửi. Không thấy thì kiểm tra thư rác.');
    }

    public function sendPassword(Request $request, OtpService $otp): RedirectResponse
    {
        $email = strtolower(trim((string) ($request->user()?->email ?? '')));
        if ($email === '') {
            return redirect()->route('account.show')->with('otp_error', 'Tài khoản chưa có Gmail.');
        }

        $request->session()->put('otp_flow', [
            'purpose' => 'password',
            'email' => $email,
            'step' => 'code',
            'ticket' => null,
        ]);

        $code = $otp->issue($email, 'password_change');
        if ($code !== null) {
            OtpMailer::dispatchAfterResponse($email, $code, 'password_change');
        }

        return redirect()->route('account.show');
    }

    public function resend(Request $request, string $purpose, OtpService $otp): RedirectResponse
    {
        $flow = $request->session()->get('otp_flow');
        $email = is_array($flow) ? (string) ($flow['email'] ?? '') : '';

        if (!$this->isValidCodeFlow($request, $purpose, $flow, $email)) {
            return redirect()->to($this->returnUrl($purpose))
                ->withErrors(['otp_code' => 'Phiên xác nhận không hợp lệ hoặc đã hết hạn.']);
        }

        $dbPurpose = self::PURPOSE_MAP[$purpose];
        $nextResend = $otp->nextResendAt($email, $dbPurpose);
        if ($nextResend !== null && $nextResend->greaterThan(CarbonImmutable::now('UTC'))) {
            return redirect()->to($this->returnUrl($purpose))
                ->with('otp_error', 'Vui lòng chờ trước khi gửi lại mã.');
        }

        $code = $otp->issue($email, $dbPurpose);
        if ($code === null) {
            return redirect()->to($this->returnUrl($purpose))
                ->with('otp_error', 'Bạn đã vượt quá số lần gửi mã trong giờ.');
        }

        OtpMailer::dispatchAfterResponse($email, $code, $dbPurpose);

        return redirect()->to($this->returnUrl($purpose))
            ->with('otp_status', 'Đã gửi lại mã xác nhận.');
    }

    public function verify(Request $request, string $purpose, OtpService $otp): RedirectResponse
    {
        $flow = $request->session()->get('otp_flow');
        $email = is_array($flow) ? (string) ($flow['email'] ?? '') : '';

        if (!$this->isValidCodeFlow($request, $purpose, $flow, $email)) {
            $request->session()->forget('otp_flow');
            if ($purpose === 'register') {
                $request->session()->forget('registration.pending');
            }

            return redirect()->to($this->returnUrl($purpose))
                ->withErrors(['otp_code' => 'Phiên xác nhận không hợp lệ hoặc đã hết hạn.']);
        }

        $code = preg_replace('/\s+/', '', (string) $request->input('code', '')) ?? '';
        $ticketId = $otp->verify($email, self::PURPOSE_MAP[$purpose], $code);

        if ($ticketId === null) {
            return redirect()->to($this->returnUrl($purpose))
                ->withErrors(['otp_code' => 'Mã xác nhận không đúng hoặc đã hết hạn.']);
        }

        if ($purpose === 'register') {
            return app(RegistrationController::class)->complete($request, $ticketId, $email);
        }

        $request->session()->put('otp_flow', [
            'purpose' => $purpose,
            'email' => $email,
            'step' => 'password',
            'ticket' => $ticketId,
        ]);

        return redirect()->to($this->returnUrl($purpose));
    }

    public function cancel(Request $request, string $purpose): RedirectResponse
    {
        $request->session()->forget('otp_flow');
        if ($purpose === 'register') {
            $request->session()->forget('registration.pending');
        }

        return redirect()->to($this->returnUrl($purpose));
    }

    private function isValidCodeFlow(Request $request, string $purpose, mixed $flow, string $email): bool
    {
        if (!isset(self::PURPOSE_MAP[$purpose]) || !is_array($flow)) {
            return false;
        }
        if (($flow['purpose'] ?? null) !== $purpose || ($flow['step'] ?? null) !== 'code' || $email === '') {
            return false;
        }
        if ($purpose === 'register') {
            $pending = $request->session()->get('registration.pending');
            return is_array($pending) && ($pending['email'] ?? null) === $email;
        }
        if ($purpose === 'password') {
            return strtolower(trim((string) ($request->user()?->email ?? ''))) === $email;
        }

        return true;
    }

    private function returnUrl(string $purpose): string
    {
        return match ($purpose) {
            'register' => route('register'),
            'forgot' => route('login'),
            'password' => route('account.show'),
        };
    }
}
