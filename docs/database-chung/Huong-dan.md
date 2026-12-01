# Chuẩn bị database MySQL cho đồ án

Mục tiêu là để backend kết nối được với `lvtn_integration` và đọc đúng số thiết bị ở từng tủ. Nếu máy đã chạy được ứng dụng, bạn có thể đi thẳng đến bước 3 để kiểm tra.

## 1. Tạo database trên máy mới

Mở MySQL Workbench, kết nối tới MySQL trên máy, mở tab SQL mới. Chạy lệnh sau bằng tài khoản có quyền tạo database:

```sql
CREATE DATABASE IF NOT EXISTS lvtn_integration CHARACTER SET utf8mb4;
USE lvtn_integration;
SELECT DATABASE();
```

Kết quả cần thấy là `lvtn_integration`.

## 2. Cấp tài khoản cho backend

Nếu đã có tài khoản kết nối, dùng lại thông tin đã cấp. Trên máy mới, thay phần mật khẩu trong ví dụ bằng mật khẩu riêng rồi chạy trong Workbench:

```sql
CREATE USER 'lvtn_equipment'@'localhost' IDENTIFIED BY 'THAY_BANG_MAT_KHAU_RIENG';
GRANT ALL PRIVILEGES ON lvtn_integration.* TO 'lvtn_equipment'@'localhost';
```

Điền tên tài khoản và mật khẩu này vào `backend/.env`. Làm theo [hướng dẫn chạy backend](../../backend/Huong-dan-chay.md) để Laravel tạo bảng và nạp dữ liệu mẫu. Khi Khang và Tài cần thấy thay đổi của nhau, cả hai phải kết nối cùng máy chủ và cùng database. Mỗi người dùng `127.0.0.1` trên máy riêng sẽ có hai bộ dữ liệu riêng.

## 3. Kiểm tra dữ liệu sau khi nạp mẫu

Trong Workbench, chạy:

```sql
USE lvtn_integration;

SELECT e.code, e.name, l.name AS tu, b.quantity AS so_luong
FROM stock_balances AS b
JOIN equipment_types AS e ON e.id = b.equipment_type_id
JOIN locations AS l ON l.id = b.location_id
JOIN rooms AS r ON r.id = l.room_id
WHERE r.code = 'P-MAU' AND e.code IN ('TB-L001', 'TB-L002')
  AND b.physical_condition = 'good' AND b.use_state = 'ready'
ORDER BY e.code, l.code;
```

Trên bộ mẫu mới nạp, kết quả gồm ba dòng:

| Mã | Thiết bị | Tủ | Số lượng |
|---|---|---|---:|
| TB-L001 | Micro không dây cầm tay | Tủ A | 7 |
| TB-L001 | Micro không dây cầm tay | Tủ B | 3 |
| TB-L002 | Đầu chuyển USB-C sang USB-A | Tủ A | 5 |

Một loại có một mã QR. Khi kiểm kê tủ A, số micro theo hồ sơ là 7. Ba chiếc ở tủ B được tính riêng.

## Khi cần thử hai file SQL bằng Workbench

Dùng một database thử **trống và riêng**. Trong Workbench, nhấp đúp tên database thử ở mục **Schemas** để chọn làm mặc định. Chọn **File → Open SQL Script**, mở [schema.mysql.sql](schema.mysql.sql), xác nhận đúng database rồi chạy toàn bộ file. Tiếp tục mở [du-lieu-mau.sql](du-lieu-mau.sql) và chạy một lần. Kiểm tra bằng truy vấn ở bước 3, đổi lệnh `USE` sang tên database thử.

Với ứng dụng Laravel, dùng migration và seeder ở hướng dẫn backend. Chỉ chọn một cách khởi tạo cho cùng một database trống.
