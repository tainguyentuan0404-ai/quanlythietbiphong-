<?php

namespace App\Http\Controllers;

use App\Support\Otp\OtpMailer;
use App\Support\Otp\OtpService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegistrationController
{
    private const NOT_INVITED = 'Gmail này chưa có trong danh sách trường cấp.';
    private const ALREADY_USED = 'Gmail này đã đăng ký. Nếu tài khoản này không phải của bạn, hãy liên hệ nhân viên phụ trách.';

    public function create()
    {
        return view('register');
    }

    public function store(Request $request, OtpService $otp): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'login' => ['bail', 'required', 'string', 'max:64', 'regex:/\A[a-zA-Z0-9._-]+\z/', 'unique:users,login'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc,filter'],
            'password' => ['bail', 'required', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'required' => 'Vui lòng nhập :attribute.',
            'string' => ':attribute không hợp lệ.',
            'max' => ':attribute tối đa :max ký tự.',
            'login.regex' => 'Tên đăng nhập chỉ dùng chữ không dấu, số, dấu chấm, gạch ngang hoặc gạch dưới.',
            'login.unique' => 'Tên đăng nhập đã được sử dụng.',
            'email.email' => 'Vui lòng nhập đúng địa chỉ Gmail.',
            'password.min' => 'Mật khẩu cần ít nhất 12 ký tự.',
            'password.regex' => 'Mật khẩu không hợp lệ hoặc vượt quá 72 byte.',
            'password.confirmed' => 'Hai lần nhập mật khẩu chưa khớp.',
        ], [
            'full_name' => 'họ tên', 'login' => 'tên đăng nhập', 'email' => 'Gmail',
            'password' => 'mật khẩu', 'password_confirmation' => 'lại mật khẩu',
        ]);

        $pending = [
            'full_name' => $data['full_name'],
            'login' => $data['login'],
            'email' => $data['email'],
            'password_hash' => Hash::make($data['password']),
        ];

        if (!config('otp.required', true)) {
            $errors = $this->createAccount($pending);
            if ($errors !== null) {
                throw ValidationException::withMessages($errors);
            }

            return redirect()->route('login')
                ->with('status', 'Đã tạo tài khoản. Bạn có thể đăng nhập bằng tên hoặc email.')
                ->withInput(['login' => $data['login']]);
        }

        $eligibilityError = $this->checkInvitationEligibility($data['email']);
        if ($eligibilityError !== null) {
            throw ValidationException::withMessages(['email' => $eligibilityError]);
        }

        $code = $otp->issue($data['email'], 'register');
        if ($code === null) {
            $nextResend = $otp->nextResendAt($data['email'], 'register');
            if ($nextResend !== null && $nextResend->greaterThan(CarbonImmutable::now('UTC'))) {
                $this->storePendingSession($request, $pending);

                return redirect()->route('register')->with('otp_status', 'Mã xác nhận trước đó vẫn còn hiệu lực.');
            }

            return redirect()->route('register')
                ->withErrors(['email' => 'Bạn đã vượt quá số lần gửi mã trong giờ.'])
                ->withInput($request->except(['password', 'password_confirmation']));
        }

        $this->storePendingSession($request, $pending);
        OtpMailer::dispatchAfterResponse($data['email'], $code, 'register');

        return redirect()->route('register');
    }

    public function complete(Request $request, int $ticketId, string $email): RedirectResponse
    {
        $pending = $request->session()->get('registration.pending');
        if (!is_array($pending) || ($pending['email'] ?? null) !== $email) {
            $request->session()->forget(['otp_flow', 'registration.pending']);

            return redirect()->route('register')->withErrors(['email' => 'Phiên đăng ký không hợp lệ hoặc đã hết hạn.']);
        }

        $otp = app(OtpService::class);
        $errors = DB::transaction(function () use ($otp, $ticketId, $email, $pending): ?array {
            if (!$otp->consume($ticketId, $email, 'register')) {
                return ['otp_code' => 'Mã xác nhận không đúng hoặc đã hết hạn.'];
            }

            return $this->createAccount($pending);
        });

        $request->session()->forget(['otp_flow', 'registration.pending']);

        if ($errors !== null) {
            return redirect()->route('register')->withErrors($errors);
        }

        return redirect()->route('login')
            ->with('status', 'Đã tạo tài khoản. Bạn có thể đăng nhập bằng tên hoặc email.')
            ->withInput(['login' => $pending['login']]);
    }

    private function checkInvitationEligibility(string $email): ?string
    {
        $invitation = DB::table('registration_invitations')->where('email', $email)->first();
        if (!$invitation) {
            return self::NOT_INVITED;
        }
        if (
            $invitation->user_id !== null
            || DB::table('users')->where('login', $invitation->email)->orWhere('email', $invitation->email)->exists()
        ) {
            return self::ALREADY_USED;
        }

        return null;
    }

    private function storePendingSession(Request $request, array $pending): void
    {
        $request->session()->put('registration.pending', $pending);
        $request->session()->put('otp_flow', [
            'purpose' => 'register',
            'email' => $pending['email'],
            'step' => 'code',
            'ticket' => null,
        ]);
    }

    private function createAccount(array $pending): ?array
    {
        try {
            return DB::transaction(function () use ($pending): ?array {
                $invitation = DB::table('registration_invitations')
                    ->where('email', $pending['email'])
                    ->lockForUpdate()
                    ->first();
                if (!$invitation) {
                    return ['email' => self::NOT_INVITED];
                }
                if (
                    $invitation->user_id !== null
                    || DB::table('users')->where('login', $invitation->email)->orWhere('email', $invitation->email)->exists()
                ) {
                    return ['email' => self::ALREADY_USED];
                }
                if (DB::table('users')->where('login', $pending['login'])->exists()) {
                    return ['login' => 'Tên đăng nhập đã được sử dụng.'];
                }

                DB::table('roles')->insertOrIgnore(['code' => 'borrower', 'name' => 'Người mượn']);
                $userId = DB::table('users')->insertGetId([
                    'full_name' => $pending['full_name'],
                    'login' => $pending['login'],
                    'email' => $invitation->email,
                    'password_hash' => $pending['password_hash'],
                    'role_id' => DB::table('roles')->where('code', 'borrower')->value('id'),
                    'is_active' => true,
                ]);
                DB::table('registration_invitations')
                    ->where('id', $invitation->id)
                    ->update(['user_id' => $userId, 'used_at' => now()]);

                return null;
            });
        } catch (UniqueConstraintViolationException) {
            if (DB::table('users')->where('login', $pending['login'])->exists()) {
                return ['login' => 'Tên đăng nhập đã được sử dụng.'];
            }

            return ['email' => self::ALREADY_USED];
        }
    }
}
