<form class="filters account-manage" method="post" action="{{ route('accounts.rename', $invitation->id) }}">
    @csrf
    <label>Họ tên<input name="full_name" value="{{ $user->full_name }}" maxlength="255" required></label>
    <div class="filter-actions"><button type="submit">Lưu họ tên</button></div>
</form>
<form method="post" action="{{ route('accounts.toggle', $invitation->id) }}">@csrf<button type="submit">{{ $user->is_active ? 'Khóa tài khoản' : 'Mở khóa' }}</button></form>
