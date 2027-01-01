@extends('emails.layout')
@php
    $font = "font-family:'Be Vietnam Pro',-apple-system,'Segoe UI',Arial,sans-serif;";
@endphp
@section('content')
<h1 style="margin:0 0 10px;font-size:21px;line-height:1.4;font-weight:600;color:#102344;{{ $font }}">Mã xác nhận</h1>
<p style="margin:0;font-size:14.5px;line-height:1.7;color:#516074;{{ $font }}">Mã có hiệu lực trong {{ $ttlMinutes }} phút.</p>
<p style="margin:0;font-size:32px;letter-spacing:6px;margin-top:20px;line-height:1.5;font-weight:600;color:#102344;{{ $font }}">{{ $code }}</p>
@endsection
