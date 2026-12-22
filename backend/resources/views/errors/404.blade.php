<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Không tìm thấy | Quản Lý Thiết Bị</title>
    <link rel="stylesheet" href="/equipment.css?v={{ filemtime(public_path('equipment.css')) }}">
</head>
<body>
    <div class="workspace">
        <main>
            <section class="panel narrow" aria-labelledby="error-404-title">
                <h1 id="error-404-title">Không tìm thấy</h1>
                <p role="alert">{{ isset($exception) && preg_match('/[^\x00-\x7F]/', $exception->getMessage()) === 1 ? $exception->getMessage() : 'Không tìm thấy trang yêu cầu.' }}</p>
                <p><a class="button primary" href="{{ auth()->check() ? auth()->user()->homePath() : route('login') }}">Quay lại trang chính</a></p>
            </section>
        </main>
    </div>
</body>
</html>
