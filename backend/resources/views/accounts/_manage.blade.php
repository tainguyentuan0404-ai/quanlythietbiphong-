<div class="account-manage">
<form class="filters" method="post" action="{{ route('accounts.rename', $invitation->id) }}">
    @csrf
    @include('accounts._return')
    <label>Họ tên<input name="full_name" value="{{ $user->full_name }}" maxlength="255" required></label>
    <div class="filter-actions"><button type="submit">Lưu họ tên</button></div>
</form>
<form method="post" action="{{ route('accounts.toggle', $invitation->id) }}" @if($user->is_active) data-confirm="Khóa tài khoản {{ $user->full_name }}?" @endif>
    @csrf
    @include('accounts._return')
    <button type="submit">{{ $user->is_active ? 'Khóa tài khoản' : 'Mở khóa' }}</button>
</form>
</div>
