<p>Xin chào {{ $fullName }},</p>
@if($kind === 'borrow_blocked')
<p>Bạn đã vi phạm hạn mượn nhiều lần trong học kỳ này nên chưa tạo được phiếu mượn mới. Bạn vẫn trả thiết bị và xem phiếu bình thường.</p>
<p><a href="{{ route('appeals.create') }}">Gửi đơn xin mở tài khoản</a></p>
@elseif($kind === 'appeal_approved')
<p>Bạn đã được mở lại quyền mượn thiết bị.</p>
@else
<p>Đơn xin mở tài khoản của bạn bị từ chối.</p>
@endif
@if($note)
<p>Ghi chú: {{ $note }}</p>
@endif
