# Chạy backend trên Windows

Cần PHP 8.3 trở lên có `pdo_mysql`, Composer và MySQL 8 đang chạy. Chuẩn bị database và tài khoản MySQL theo [hướng dẫn database chung](../docs/database-chung/Huong-dan.md).

**Máy đã cài xong:** mở PowerShell trong `backend` và làm bước 4. Các bước 1–3 dành cho lần thiết lập đầu tiên.

## 1. Cài thư viện và cấu hình kết nối

Từ thư mục gốc của repo, mở PowerShell và chạy:

```powershell
cd backend
composer install
if (!(Test-Path .env)) { Copy-Item .env.example .env }
notepad .env
```

Trong `.env`, điền thông tin kết nối MySQL trên máy rồi lưu file:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lvtn_integration
DB_USERNAME=lvtn_equipment
DB_PASSWORD="mat_khau_MySQL_cua_ban"
```

Nếu `APP_KEY` còn trống, chạy `php artisan key:generate` một lần. Giữ `.env` trên máy.

## 2. Tạo bảng và nạp mẫu

Kiểm tra lại tên database trong `.env`, rồi chạy trong cùng cửa sổ:

```powershell
php artisan migrate
php artisan db:seed
php artisan migrate:status
```

Kết quả cần thấy là 5 migration có trạng thái **Ran**. Nếu database đã được nhóm nạp mẫu, bỏ qua lệnh seed. Khi lấy code mới có thay đổi bảng, chạy `php artisan migrate` để áp dụng migration còn thiếu. Giữ dữ liệu trên `lvtn_integration`; tránh các lệnh reset như `migrate:fresh`.

## 3. Tạo tài khoản đăng nhập web

Nếu đã có tài khoản nhân viên thì dùng lại. Để tạo tài khoản mới, thay `khang` và `Khang` bằng tên đăng nhập và tên hiển thị của bạn:

```powershell
php artisan equipment:create-staff khang "Khang"
```

Nhập mật khẩu 12–72 ký tự hai lần. Khi thấy **Đã tạo tài khoản phụ trách**, dùng tài khoản này ở màn hình đăng nhập. Tài khoản `lvtn_equipment` ở bước 1 chỉ dùng để Laravel kết nối MySQL.

Nếu PowerShell 5.1 báo không đọc được mật khẩu, dùng cách nhập ẩn sau:

```powershell
$credential = Get-Credential -UserName khang -Message "Nhap mat khau cho tai khoan web"
$credential.GetNetworkCredential().Password | php artisan equipment:create-staff khang "Khang" --password-stdin
```

## 4. Mở giao diện và kiểm tra

```powershell
php artisan serve --host=127.0.0.1
```

Mở địa chỉ mà PowerShell hiển thị và đăng nhập. Giữ cửa sổ này mở khi dùng ứng dụng; nhấn **Ctrl+C** khi muốn dừng.

1. Vào **Thiết bị**, tìm `TB-L001`. Với dữ liệu mẫu ban đầu, micro có 7 chiếc ở tủ A và 3 ở tủ B.
2. Vào **Kiểm kê**, nhập mã `TB-L001` hoặc bấm **Quét QR** bằng camera để mở chi tiết loại micro. Khi lập đợt cho riêng tủ A, có thể nhập tay hoặc bấm **Quét QR** để định vị dòng micro trong tủ; camera tự tắt sau khi quét hoặc khi bấm **Đóng camera**. Trình duyệt thiếu camera hoặc từ chối quyền vẫn nhập mã tay bình thường. Phần giải mã QR ngoại tuyến dùng thư viện đóng gói tại chỗ `jsQR` v1.4.0 (MIT License, Copyright (c) 2017 Cosmo Wolfe).

## Khi cần chạy kiểm thử

Mở PowerShell riêng trong `backend`. Chuẩn bị database thử `lvtn_test` và tài khoản MySQL có quyền trên database đó. Các bước sau dùng cổng MySQL mặc định; chỉnh cổng nếu máy thử dùng cổng khác.

```powershell
$env:APP_ENV = 'testing'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_DATABASE = 'lvtn_test'
$testLogin = Get-Credential -Message 'Tai khoan MySQL danh cho lvtn_test'
$env:DB_USERNAME = $testLogin.UserName
$env:DB_PASSWORD = $testLogin.GetNetworkCredential().Password
php artisan config:clear
php artisan migrate
php vendor/bin/phpunit --testdox
```

Xem kết quả từng bài ở cuối cửa sổ. Đóng cửa sổ kiểm thử sau khi chạy để lần mở backend tiếp theo dùng lại cấu hình trong `.env`.
