<p>Xin chào {{ $borrowRequest->full_name }},</p>
@if($kind === 'approved')
<p>Phiếu mượn #{{ $borrowRequest->id }} đã được duyệt. Hẹn nhận lúc {{ \App\Support\LocalTime::format($borrowRequest->pickup_at) }}.</p>
@elseif($kind === 'rejected')
<p>Phiếu mượn #{{ $borrowRequest->id }} bị từ chối.</p>
<p>Lý do: {{ $borrowRequest->rejection_reason }}</p>
@elseif($kind === 'due_soon')
<p>Phiếu mượn #{{ $borrowRequest->id }} đến hạn trả lúc {{ \App\Support\LocalTime::format($borrowRequest->due_at) }}.</p>
@else
<p>Phiếu mượn #{{ $borrowRequest->id }} đã quá hạn trả từ {{ \App\Support\LocalTime::format($borrowRequest->due_at) }}.</p>
@endif
<ul>
@foreach($items as $item)
<li>{{ $item->name }}: {{ $item->quantity }}</li>
@endforeach
</ul>
<p><a href="{{ route('personal.borrowing.show', $borrowRequest->id) }}">Xem phiếu</a></p>
