<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Quản Lý Thiết Bị</title>
    <link rel="stylesheet" href="/equipment.css?v={{ filemtime(public_path('equipment.css')) }}">
</head>
<body @if(request()->routeIs('login', 'register')) class="login-page"@endif>
    @if(!request()->routeIs('login', 'register') && auth()->check())
    <aside id="app-sidebar" class="sidebar" aria-label="Thanh bên">
        <div class="sidebar-head">
            <a class="brand" href="/equipment">@include('partials.brand-icon')<span>Quản Lý Thiết Bị</span></a>
            <button type="button" class="sidebar-close" data-menu-close aria-label="Đóng menu">@include('partials.icon', ['name' => 'x-lg', 'size' => 16])</button>
        </div>
        <p class="subtitle">Quản lý phòng thực hành</p>
        <nav aria-label="Điều hướng">
            <p class="nav-label">Nghiệp vụ</p>
            <details open>
                <summary>{{ auth()->user()->canManageEquipment() ? 'Thiết bị & Kiểm kê' : 'Thiết bị' }}</summary>
                <div class="nav-children">
                    <a class="{{ request()->is('equipment*') ? 'active' : '' }}" href="/equipment">@include('partials.icon', ['name' => 'pc-display-horizontal'])<span>Thiết bị</span></a>
                    @if(auth()->user()->canManageEquipment())
                        <a class="{{ request()->is('inventory*') ? 'active' : '' }}" href="/inventory-sessions">@include('partials.icon', ['name' => 'clipboard-check'])<span>Kiểm kê</span></a>
                    @endif
                </div>
            </details>
            @if(auth()->user()->canAccessBorrowing())
                <a class="{{ request()->is('borrowing*') ? 'active' : '' }}" href="{{ route('borrowing.index') }}">Mượn trả thiết bị</a>
            @endif
            @if(auth()->user()->canManageEquipment() || auth()->user()->canAccessBorrowing())
                <a class="{{ request()->is('maintenance*') ? 'active' : '' }}" href="{{ route('maintenance.index') }}">Báo hỏng &amp; Bảo trì</a>
            @endif
            @if(auth()->user()->canAccessBorrowing())
                <a class="{{ request()->is('history*') ? 'active' : '' }}" href="{{ route('history.index') }}">Lịch sử &amp; Báo cáo</a>
            @endif
        </nav>
    </aside>
    <div class="sidebar-backdrop" data-menu-backdrop hidden></div>
    @endif
    <div class="workspace">
    @if(!request()->routeIs('login', 'register') && auth()->check())
    <header>
        <button type="button" class="menu-toggle" data-menu-toggle aria-controls="app-sidebar" aria-expanded="false" aria-label="Mở menu điều hướng">@include('partials.icon', ['name' => 'list', 'size' => 18])</button>
        <a class="header-brand" href="/equipment">Quản Lý Thiết Bị</a>
        <div class="account"><span>{{ auth()->user()->full_name }}</span><form method="post" action="/logout">@csrf<button>Đăng xuất</button></form></div>
    </header>
    @endif
    <main>
        @if(!request()->routeIs('login', 'register'))
            @php $suppressTopErrors = in_array(session('_equipment_modal'), ['create', 'edit'], true) || ($errors->any() && (old('create_mode') === 'modal' || old('edit_mode') === 'modal')); @endphp
            @if(session('status'))
                <p role="status" class="message">
                    <span>{{ session('status') }}</span>
                    @if(session('status_link_url'))
                        <a class="message-link" href="{{ session('status_link_url') }}">{{ session('status_link_label', 'Xem chi tiết') }}</a>
                    @endif
                </p>
            @endif
            @if($errors->any() && !$suppressTopErrors)
                <div role="alert" class="errors"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
        @endif
        @yield('content')
    </main>
    </div>
    @if(!request()->routeIs('login', 'register') && auth()->check())
    <script src="/nav.js?v={{ filemtime(public_path('nav.js')) }}" defer></script>
    @endif
</body>
</html>
