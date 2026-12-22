<div class="account-manage">
<form class="filters" method="post" action="{{ route('accounts.rename', $invitation->id) }}">
    @csrf
    @include('accounts._return')
    <label>Họ tên<input name="full_name" value="{{ $user->full_name }}" maxlength="255" required></label>
    <div class="filter-actions"><button type="submit">Lưu họ tên</button></div>
</form>
<div class="account-manage-actions">
<form method="post" action="{{ route('accounts.toggle', $invitation->id) }}" @if($user->is_active) data-confirm="Khóa tài khoản {{ $user->full_name }}?" @endif>
    @csrf
    @include('accounts._return')
    <button type="submit">{{ $user->is_active ? 'Khóa tài khoản' : 'Mở khóa' }}</button>
</form>
@if($user->is_active)
<form method="post" action="{{ route('accounts.password', $invitation->id) }}" data-confirm="Đặt lại mật khẩu của {{ $user->full_name }}? Mật khẩu tạm sẽ gửi tới {{ $user->email ?? $invitation->email }}.">
    @csrf
    @include('accounts._return')
    <button type="submit">Đặt lại mật khẩu</button>
</form>
@endif
@if($limitStatus['blocked'])
<form method="post" action="{{ route('accounts.reopen', $invitation->id) }}" data-confirm="Mở lại quyền mượn cho {{ $user->full_name }}?">
    @csrf
    @include('accounts._return')
    <button type="submit">Mở lại quyền mượn</button>
</form>
@endif
</div>
</div>
