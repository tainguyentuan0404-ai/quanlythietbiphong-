<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <title>@yield('title') | Quản Lý Thiết Bị</title>
    <link rel="stylesheet" href="/equipment.css?v={{ filemtime(public_path('equipment.css')) }}">
    @yield('styles')
</head>
<body @if(request()->routeIs('login', 'register', 'password.force')) class="login-page"@endif>
    @if(!request()->routeIs('login', 'register', 'password.force') && auth()->check())
    <aside id="app-sidebar" class="sidebar" aria-label="Thanh bên">
        <div class="sidebar-head">
            <a class="brand" href="{{ route('dashboard') }}">@include('partials.brand-icon')<span>Quản Lý Thiết Bị</span></a>
            <button type="button" class="sidebar-close" data-menu-close aria-label="Đóng menu">@include('partials.icon', ['name' => 'x-lg', 'size' => 16])</button>
        </div>
        <p class="subtitle">Quản lý phòng thực hành</p>
        <nav aria-label="Điều hướng">
            <p class="nav-group-label">Tổng hợp</p>
            <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}">@include('partials.icon', ['name' => 'speedometer2'])<span>Tổng quan</span></a>
            @if(auth()->user()->canManageEquipment())
            <a class="{{ request()->is('schedule*') ? 'active' : '' }}" href="{{ route('schedule.index') }}">@include('partials.icon', ['name' => 'calendar3'])<span>Lịch phòng</span></a>
            @endif
            <p class="nav-group-label">Thiết bị &amp; Kiểm kê</p>
            <a class="{{ request()->is('equipment*') ? 'active' : '' }}" href="/equipment">@include('partials.icon', ['name' => 'pc-display-horizontal'])<span>Thiết bị</span></a>
            <a class="{{ request()->is('rooms*') ? 'active' : '' }}" href="{{ route('rooms.index') }}">@include('partials.icon', ['name' => 'boxes'])<span>Phòng và tủ</span></a>
            <a class="{{ request()->is('categories*') ? 'active' : '' }}" href="{{ route('categories.index') }}">@include('partials.icon', ['name' => 'files'])<span>Nhóm thiết bị</span></a>
            <a class="{{ request()->is('inventory*') ? 'active' : '' }}" href="/inventory-sessions">@include('partials.icon', ['name' => 'clipboard-check'])<span>Kiểm kê</span></a>
            @if(auth()->user()->canAccessBorrowing() || auth()->user()->canManageEquipment())
            <p class="nav-group-label">Mượn trả &amp; Bảo trì</p>
            @if(auth()->user()->canAccessBorrowing())
            <a class="{{ request()->is('borrowing*') ? 'active' : '' }}" href="{{ route('borrowing.index') }}">@include('partials.icon', ['name' => 'journal-arrow-up'])<span>Mượn trả thiết bị</span></a>
            <a href="{{ route('borrower.home') }}">@include('partials.icon', ['name' => 'journal-plus'])<span>Cổng mượn cá nhân</span></a>
            @endif
            <a class="{{ request()->is('maintenance*') ? 'active' : '' }}" href="{{ route('maintenance.index') }}">@include('partials.icon', ['name' => 'tools'])<span>Báo hỏng &amp; Bảo trì</span></a>
            @if(auth()->user()->canAccessBorrowing())
            <a class="{{ request()->is('history*') ? 'active' : '' }}" href="{{ route('history.index') }}">@include('partials.icon', ['name' => 'clock-history'])<span>Lịch sử &amp; Báo cáo</span></a>
            @endif
            @endif
            <p class="nav-group-label">Hệ thống</p>
            @if(auth()->user()->canManageEquipment())
            <a class="{{ request()->is('accounts*') ? 'active' : '' }}" href="{{ route('accounts.index') }}">@include('partials.icon', ['name' => 'people'])<span>Quản lý tài khoản</span></a>
            @endif
            <a class="{{ request()->routeIs('account.*') ? 'active' : '' }}" href="{{ route('account.show') }}">@include('partials.icon', ['name' => 'person-circle'])<span>Tài khoản của tôi</span></a>
        </nav>
    </aside>
    <div class="sidebar-backdrop" data-menu-backdrop hidden></div>
    @endif
    <div class="workspace">
    @if(!request()->routeIs('login', 'register', 'password.force') && auth()->check())
    <header>
        <button type="button" class="menu-toggle" data-menu-toggle aria-controls="app-sidebar" aria-expanded="false" aria-label="Mở menu điều hướng">@include('partials.icon', ['name' => 'list', 'size' => 18])</button>
        <a class="header-brand" href="{{ route('dashboard') }}">Quản Lý Thiết Bị</a>
        <div class="account">@include('partials.notification-bell')<a class="account-profile-link" href="{{ route('account.show') }}" aria-label="Tài khoản của tôi: {{ auth()->user()->full_name }}">@include('partials.icon', ['name' => 'person-circle'])<span>{{ auth()->user()->full_name }}</span></a><form method="post" action="/logout">@csrf<button>Đăng xuất</button></form></div>
    </header>
    @endif
    <main>
        @if(!request()->routeIs('login', 'register', 'password.force'))
            @php $suppressTopErrors = request()->routeIs('account.show') || in_array(session('_equipment_modal'), ['create', 'edit', 'import'], true) || session()->has('_invitation_modal') || ($errors->any() && (old('create_mode') === 'modal' || old('edit_mode') === 'modal')); @endphp
            @if(session('status'))
                <p role="status" class="message">
                    <span>{{ session('status') }}</span>
                    @if(session('status_link_url'))
                        <a class="message-link" href="{{ session('status_link_url') }}">{{ session('status_link_label', 'Xem chi tiết') }}</a>
                    @endif
                </p>
            @endif
            @if($errors->any() && !$suppressTopErrors)
                <div role="alert" class="errors"><ul>@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
        @endif
        @yield('content')
    </main>
    </div>
    @if(!request()->routeIs('login', 'register', 'password.force') && auth()->check())
    <script src="/notification-bell.js?v={{ filemtime(public_path('notification-bell.js')) }}" defer></script>
    <script src="/nav.js?v={{ filemtime(public_path('nav.js')) }}" defer></script>
    @endif
</body>
</html>
