<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Không mở được trang này | Quản Lý Thiết Bị</title>
    <link rel="stylesheet" href="/equipment.css?v={{ filemtime(public_path('equipment.css')) }}">
</head>
<body>
    <div class="workspace">
        <main>
            <section class="panel narrow" aria-labelledby="error-405-title">
                <h1 id="error-405-title">Không mở được trang này</h1>
                <p role="alert">Quay lại trang trước và thao tác lại.</p>
                <p><a class="button primary" href="{{ auth()->check() ? auth()->user()->homePath() : route('login') }}">Quay lại trang chính</a></p>
            </section>
        </main>
    </div>
</body>
</html>
