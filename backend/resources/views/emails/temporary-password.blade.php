@extends('emails.layout')
@php
    $font = "font-family:'Be Vietnam Pro',-apple-system,'Segoe UI',Arial,sans-serif;";
@endphp
@section('content')
<h1 style="margin:0 0 10px;font-size:21px;line-height:1.4;font-weight:600;color:#102344;{{ $font }}">Mật khẩu tạm</h1>
<p style="margin:0;font-size:14.5px;line-height:1.7;color:#516074;{{ $font }}">Xin chào {{ $fullName }}, nhân viên phụ trách phòng thực hành đã đặt lại mật khẩu của bạn.</p>
<p style="margin:24px 0 4px;font-size:13px;color:#516074;{{ $font }}">Tên đăng nhập</p>
<p style="margin:0;font-size:16px;line-height:1.5;font-weight:600;color:#102344;{{ $font }}">{{ $login }}</p>
<p style="margin:24px 0 4px;font-size:13px;color:#516074;{{ $font }}">Mật khẩu tạm</p>
<p style="margin:0;font-size:20px;line-height:1.5;font-weight:600;color:#102344;font-family:Consolas,Menlo,monospace;">{{ $password }}</p>
<p style="margin:24px 0 0;font-size:14.5px;line-height:1.7;color:#516074;{{ $font }}">Đăng nhập bằng mật khẩu tạm rồi đặt mật khẩu mới.</p>
@endsection
