<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Thao tác quá nhanh | Quản Lý Thiết Bị</title>
    <link rel="stylesheet" href="/equipment.css?v={{ filemtime(public_path('equipment.css')) }}">
</head>
<body>
    <div class="workspace">
        <main>
            <section class="panel narrow" aria-labelledby="error-429-title">
                <h1 id="error-429-title">Thao tác quá nhanh</h1>
                <p role="alert">Bạn đã thao tác quá nhiều lần. Vui lòng đợi một phút rồi thử lại.</p>
                <p><a class="button primary" href="{{ auth()->check() ? auth()->user()->homePath() : route('login') }}">Quay lại trang chính</a></p>
            </section>
        </main>
    </div>
</body>
</html>
