<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · Quản Lý Thiết Bị</title>
    <link rel="stylesheet" href="/equipment.css?v={{ filemtime(public_path('equipment.css')) }}">
    <link rel="stylesheet" href="/borrower.css?v={{ filemtime(public_path('borrower.css')) }}">
</head>
<body class="borrower-portal">
    @php
        $currentUser = auth()->user();
        $nameParts = preg_split('/\s+/u', trim((string) $currentUser->full_name)) ?: [];
        $initials = '';
        if (count($nameParts) === 1 && $nameParts[0] !== '') {
            $initials = mb_strtoupper(mb_substr($nameParts[0], 0, 2, 'UTF-8'), 'UTF-8');
        } elseif (count($nameParts) > 1) {
            $firstWord = $nameParts[count($nameParts) - 2];
            $lastWord = $nameParts[count($nameParts) - 1];
            $initials = mb_strtoupper(mb_substr($firstWord, 0, 1, 'UTF-8').mb_substr($lastWord, 0, 1, 'UTF-8'), 'UTF-8');
        }
    @endphp
    @php
        $isStaffManager = $currentUser && $currentUser->canManageEquipment();
        $myRequestsRoute = $isStaffManager ? route('personal.borrowing.index') : route('borrowing.index');
        $myRequestsActive = $isStaffManager
            ? (request()->routeIs('personal.borrowing.*') || request()->routeIs('personal.maintenance.*'))
            : (request()->is('borrowing*') || request()->is('maintenance*'));
    @endphp
    <header class="bp-header">
        <div class="bp-header-inner">
            <a class="bp-brand" href="{{ route('borrower.home') }}">@include('partials.brand-icon')<span>Quản Lý Thiết Bị</span></a>
            <nav class="bp-nav" aria-label="Điều hướng người mượn">
                <a class="{{ request()->routeIs('borrower.home') ? 'active' : '' }}" href="{{ route('borrower.home') }}">@include('partials.icon', ['name' => 'journal-arrow-up'])<span>Mượn thiết bị</span></a>
                <a class="{{ $myRequestsActive ? 'active' : '' }}" href="{{ $myRequestsRoute }}">@include('partials.icon', ['name' => 'files'])<span>Phiếu của tôi</span></a>
            </nav>
            <div class="bp-account">
                @if($isStaffManager)
                    <a class="bp-manage-link" href="{{ route('dashboard') }}">@include('partials.icon', ['name' => 'speedometer2'])<span>Về trang quản lý</span></a>
                @endif
                <span class="bp-avatar" aria-hidden="true">{{ $initials }}</span>
                <span class="bp-user-name">{{ $currentUser->full_name }}</span>
                <form method="post" action="/logout">@csrf<button type="submit" class="bp-logout">Đăng xuất</button></form>
            </div>
        </div>
    </header>
    @yield('hero')
    <main class="bp-main">
        @if(session('status'))<p role="status" class="message">{{ session('status') }}</p>@endif
        @if($errors->any())
            <div role="alert" class="errors"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('content')
    </main>
</body>
</html>
