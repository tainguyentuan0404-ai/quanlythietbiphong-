<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <title>@yield('title') | Quản Lý Thiết Bị</title>
    <link rel="stylesheet" href="/equipment.css?v={{ filemtime(public_path('equipment.css')) }}">
    <link rel="stylesheet" href="/borrower.css?v={{ filemtime(public_path('borrower.css')) }}">
</head>
<body class="borrower-portal">
    @php $currentUser = auth()->user(); @endphp
    @php
        $isStaffManager = $currentUser && $currentUser->canManageEquipment();
        $myRequestsRoute = $isStaffManager ? route('personal.borrowing.index') : route('borrowing.index');
        $creating = request()->routeIs('personal.borrowing.create', 'borrowing.create');
        $myRequestsActive = $isStaffManager
            ? (request()->routeIs('personal.borrowing.*') || request()->routeIs('personal.maintenance.*')) && !$creating
            : (request()->is('borrowing*') || request()->is('maintenance*') || request()->routeIs('personal.*')) && !$creating;
    @endphp
    <header class="bp-header">
        <div class="bp-header-inner">
            <a class="bp-brand" href="{{ route('borrower.home') }}">@include('partials.brand-icon')<span>Quản Lý Thiết Bị</span></a>
            <nav class="bp-nav" aria-label="Điều hướng người mượn">
                <a class="{{ request()->routeIs('borrower.*') || $creating ? 'active' : '' }}" href="{{ route('borrower.home') }}">@include('partials.icon', ['name' => 'journal-arrow-up'])<span>Mượn thiết bị</span></a>
                <a class="{{ $myRequestsActive ? 'active' : '' }}" href="{{ $myRequestsRoute }}">@include('partials.icon', ['name' => 'files'])<span>Phiếu của tôi</span></a>
            </nav>
            <div class="bp-account">
                @if($isStaffManager)
                    <a class="bp-manage-link" href="{{ route('dashboard') }}" aria-label="Về trang quản lý">@include('partials.icon', ['name' => 'speedometer2'])<span>Về trang quản lý</span></a>
                @endif
                @include('partials.notification-bell')
                <div class="bp-account-menu" data-account-menu>
                    <button type="button" class="bp-account-trigger" id="account-menu-button" aria-haspopup="menu" aria-expanded="false" aria-controls="account-menu" aria-label="Tài khoản {{ $currentUser->full_name }}">
                        <span class="bp-avatar" aria-hidden="true">{{ $currentUser->initials() }}</span>
                        <span class="bp-user-name" aria-hidden="true">{{ $currentUser->full_name }}</span>
                    </button>
                    <div class="bp-menu" id="account-menu" role="menu" aria-labelledby="account-menu-button" hidden>
                        <div class="bp-menu-head" role="presentation">
                            <strong>{{ $currentUser->full_name }}</strong>
                            <span>{{ $currentUser->email ?? $currentUser->login }}</span>
                        </div>
                        <a role="menuitem" tabindex="-1" href="{{ route('account.show') }}">@include('partials.icon', ['name' => 'person-circle'])<span>Tài khoản của tôi</span></a>
                        <a role="menuitem" tabindex="-1" href="{{ route('account.show') }}#doi-mat-khau">@include('partials.icon', ['name' => 'key'])<span>Đổi mật khẩu</span></a>
                        <div class="bp-menu-separator" role="separator"></div>
                        <form method="post" action="/logout" role="none">@csrf<button type="submit" role="menuitem" tabindex="-1">@include('partials.icon', ['name' => 'box-arrow-right'])<span>Đăng xuất</span></button></form>
                    </div>
                </div>
            </div>
        </div>
    </header>
    <main class="bp-main">
        @if(session('status'))<p role="status" class="message">{{ session('status') }}</p>@endif
        @if($errors->any() && !request()->routeIs('account.show'))
            <div role="alert" class="errors"><ul>@foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
    <script src="/notification-bell.js?v={{ filemtime(public_path('notification-bell.js')) }}" defer></script>
    <script src="/account-menu.js?v={{ filemtime(public_path('account-menu.js')) }}" defer></script>
</body>
</html>
