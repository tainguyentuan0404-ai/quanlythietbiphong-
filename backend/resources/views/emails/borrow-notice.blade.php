@php
    $font = "font-family:'Be Vietnam Pro',-apple-system,'Segoe UI',Arial,sans-serif;";
    [$title, $lead, $label, $value] = match ($kind) {
        'approved' => ['Phiếu mượn đã được duyệt', 'bạn đến nhận thiết bị đúng giờ hẹn.', 'Hẹn nhận lúc', \App\Support\LocalTime::format($borrowRequest->pickup_at)],
        'rejected' => ['Phiếu mượn bị từ chối', 'phiếu của bạn chưa được duyệt.', 'Lý do', $borrowRequest->rejection_reason],
        'due_soon' => ['Thiết bị sắp đến hạn trả', 'bạn nhớ trả thiết bị đúng hạn.', 'Hạn trả', \App\Support\LocalTime::format($borrowRequest->due_at)],
        default => ['Thiết bị đã quá hạn trả', 'bạn trả thiết bị sớm nhất có thể.', 'Quá hạn từ', \App\Support\LocalTime::format($borrowRequest->due_at)],
    };
    $valueColor = $kind === 'overdue' ? '#a13d32' : '#102344';
@endphp
<div style="margin:0;padding:24px 12px;background:#eef2f6;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:540px;margin:0 auto;background:#ffffff;border:1px solid #dce3ec;border-top:4px solid #245ba8;border-radius:8px;border-collapse:separate;">
<tr><td style="padding:18px 32px;border-bottom:1px solid #dce3ec;font-size:16px;font-weight:600;color:#102344;{{ $font }}">Quản Lý Thiết Bị</td></tr>
<tr><td style="padding:28px 32px 32px;">
<h1 style="margin:0 0 10px;font-size:21px;line-height:1.4;font-weight:600;color:#102344;{{ $font }}">{{ $title }}</h1>
<p style="margin:0;font-size:14.5px;line-height:1.7;color:#516074;{{ $font }}">Xin chào {{ $borrowRequest->full_name }}, {{ $lead }}</p>
<p style="margin:24px 0 4px;font-size:13px;color:#516074;{{ $font }}">{{ $label }}</p>
<p style="margin:0;font-size:20px;line-height:1.5;font-weight:600;color:{{ $valueColor }};{{ $font }}">{{ $value }}</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:24px;border:1px solid #dce3ec;border-radius:6px;border-collapse:separate;">
<tr><td style="padding:10px 16px;background:#f5f7fa;font-size:13px;color:#516074;{{ $font }}">Thiết bị</td><td align="right" style="padding:10px 16px;background:#f5f7fa;font-size:13px;color:#516074;{{ $font }}">Phiếu #{{ $borrowRequest->id }}</td></tr>
@foreach($items as $item)
<tr><td style="padding:11px 16px;border-top:1px solid #dce3ec;font-size:14.5px;color:#182436;{{ $font }}">{{ $item->name }}</td><td align="right" style="padding:11px 16px;border-top:1px solid #dce3ec;font-size:14.5px;color:#182436;white-space:nowrap;{{ $font }}">× {{ $item->quantity }}</td></tr>
@endforeach
</table>
<p style="margin:26px 0 0;"><a href="{{ route('personal.borrowing.show', $borrowRequest->id) }}" style="display:inline-block;padding:11px 20px;border-radius:6px;background:#245ba8;color:#ffffff;font-size:14.5px;font-weight:600;text-decoration:none;{{ $font }}">Xem phiếu</a></p>
</td></tr>
</table>
</div>
