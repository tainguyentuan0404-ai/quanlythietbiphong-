<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SandboxInboxController
{
    private const PURPOSE_LABELS = [
        'register' => 'Đăng ký',
        'password_reset' => 'Quên mật khẩu',
        'password_change' => 'Đổi mật khẩu',
    ];

    public function index(Request $request)
    {
        abort_unless(config('otp.sandbox_enabled', false), 404);
        abort_unless($request->user()->canManageEquipment(), 403);

        $messages = DB::table('otp_sandbox_messages')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return view('sandbox-inbox', [
            'messages' => $messages,
            'purposeLabels' => self::PURPOSE_LABELS,
        ]);
    }
}
