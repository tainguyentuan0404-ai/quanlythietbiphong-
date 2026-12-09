@extends('layout')
@section('title', 'Hộp thư thử nghiệm')
@section('content')
<div class="heading">
    <h1>Hộp thư thử nghiệm</h1>
</div>
<section class="panel">
    <div class="scroll"><table class="table-cards">
        <thead><tr><th>Gmail</th><th>Mục đích</th><th>Mã</th><th>Thời điểm</th></tr></thead>
        <tbody>
            @forelse($messages as $message)
                <tr>
                    <td data-label="Gmail">{{ $message->email }}</td>
                    <td data-label="Mục đích">{{ $purposeLabels[$message->purpose] ?? $message->purpose }}</td>
                    <td data-label="Mã"><span class="code">{{ $message->code }}</span></td>
                    <td data-label="Thời điểm">{{ \App\Support\LocalTime::format($message->created_at, 'd/m/Y H:i:s') }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Chưa có mã nào.</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection
