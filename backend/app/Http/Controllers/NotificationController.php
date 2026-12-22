<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController
{
    public function open(Request $request, int $id)
    {
        $notification = DB::table('notifications')->where('id', $id)->where('user_id', $request->user()->id)->first(['url']);
        abort_unless($notification, 404);
        DB::table('notifications')->where('id', $id)->whereNull('read_at')->update(['read_at' => now('UTC')]);

        return redirect($notification->url);
    }

    public function readAll(Request $request)
    {
        DB::table('notifications')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now('UTC')]);

        return back();
    }
}
