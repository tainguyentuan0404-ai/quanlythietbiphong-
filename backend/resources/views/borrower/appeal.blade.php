@extends('layouts.borrower')
@section('title', 'Xin mở lại quyền mượn')
@section('content')
<div class="page-narrow">
    <div class="heading"><h1>Xin mở lại quyền mượn</h1><a class="button" href="{{ route('borrower.home') }}">Quay lại</a></div>
    <section class="panel">
        <h2>Vi phạm trong học kỳ này: {{ $limitStatus['count'] }}/{{ $limitStatus['limit'] }}</h2>
        <div class="scroll"><table class="table-cards">
            <thead><tr><th>Phiếu</th><th>Lý do</th><th>Hạn trả</th></tr></thead>
            <tbody>
                @foreach($limitStatus['violations'] as $violation)
                    <tr>
                        <td data-label="Phiếu"><a href="{{ route('personal.borrowing.show', $violation->id) }}">#{{ $violation->id }}</a></td>
                        <td data-label="Lý do">{{ $violation->label }}</td>
                        <td data-label="Hạn trả">{{ \App\Support\LocalTime::format($violation->due_at) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </section>
    @unless($limitStatus['pending'])
        <section class="panel">
            <h2>Gửi đơn</h2>
            <form class="fields" method="post" action="{{ route('appeals.store') }}">
                @csrf
                <label>Lý do<textarea name="reason" rows="4" maxlength="1000" required>{{ old('reason') }}</textarea></label>
                <div><button class="primary" type="submit">Gửi đơn</button></div>
            </form>
        </section>
    @endunless
    @if($appeals->isNotEmpty())
        <section class="panel">
            <h2>Đơn đã gửi</h2>
            @foreach($appeals as $appeal)
                <article class="activity-entry">
                    <strong>{{ ['pending' => 'Đang chờ xử lý', 'approved' => 'Đã duyệt', 'rejected' => 'Bị từ chối'][$appeal->status] }}</strong>
                    <p>{{ $appeal->reason }}</p>
                    @if($appeal->decision_note)<p>Ghi chú: {{ $appeal->decision_note }}</p>@endif
                    <div class="activity-meta"><span>{{ \App\Support\LocalTime::format($appeal->created_at) }}</span></div>
                </article>
            @endforeach
        </section>
    @endif
</div>
@endsection
