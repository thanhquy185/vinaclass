# Laravel Project Guide

## 1. Cài đặt project

Sau khi clone project về:

```bash
composer install
```

---

# 2. Chạy project

Chạy server Laravel:

```bash
php artisan serve
```

## Gửi mã OTP đăng ký và khôi phục mật khẩu

Ứng dụng cần một dịch vụ SMTP đang hoạt động. Nếu `MAIL_HOST=mailhog` nhưng
Laravel chạy trực tiếp trên máy (không ở trong cùng mạng Docker với MailHog),
tên `mailhog` sẽ không phân giải được và yêu cầu gửi mã trả về HTTP 503.

Để thử nghiệm trên máy, khởi động Docker Desktop rồi chạy ở thư mục gốc dự án:

```bash
docker compose -f compose.mail.yml up -d
```

Trong `server/.env`, dùng `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`,
`MAIL_PORT=1025`, `MAIL_ENCRYPTION=null`, `MAIL_USERNAME=null` và
`MAIL_PASSWORD=null`. Sau khi sửa `.env`, chạy `php artisan config:clear` và
khởi động lại Laravel. Mã OTP sẽ xuất hiện tại `http://localhost:8025`;
Mailpit chỉ thu email thử nghiệm, **không gửi vào hộp thư thật**.

Để người dùng nhận email thật, thay các giá trị `MAIL_HOST`, `MAIL_PORT`,
`MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` và `MAIL_FROM_ADDRESS`
bằng thông tin của dịch vụ SMTP đã cấu hình. Không dùng `MAIL_MAILER=log` hoặc
`array` cho luồng đăng ký thực tế vì ứng dụng sẽ báo gửi thành công dù không
có email nào đến người dùng.

Với Gmail cá nhân, cấu hình trong `server/.env`:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=dia-chi-gmail-gui-ma@gmail.com
MAIL_PASSWORD="mat-khau-ung-dung"
MAIL_FROM_ADDRESS=dia-chi-gmail-gui-ma@gmail.com
MAIL_FROM_NAME="VinaClass"
```

`MAIL_PASSWORD` là **mật khẩu ứng dụng**, không phải mật khẩu đăng nhập Gmail.
Tài khoản gửi cần bật Xác minh 2 bước rồi tạo mật khẩu ứng dụng trong phần
Bảo mật tài khoản Google. Với Google Workspace, quản trị viên có thể hạn chế
mật khẩu ứng dụng; khi đó cần phương án SMTP do quản trị viên cung cấp.
Sau khi điền thông tin, chạy `php artisan config:clear` và khởi động lại
backend. Không đưa mật khẩu ứng dụng vào mã nguồn hoặc commit `.env`.

## Queue worker cho tác vụ tự nộp bài thi

`QUEUE_CONNECTION=database` được dùng để xếp lịch job tự nộp bài. Các migration tạo bảng `jobs` và `failed_jobs`; sau `php artisan migrate`, cần có worker chạy liên tục để xử lý các job đến hạn.

Trong môi trường phát triển, mở Terminal thứ hai ở thư mục `server`:

```bash
php artisan queue:work database --queue=default --sleep=1 --tries=3 --backoff=10 --timeout=30
```

Lệnh này chạy liên tục cho đến khi dừng tiến trình. Mỗi lượt thi được xếp job tại hạn máy chủ tính được cộng thêm 10 giây; nếu không có worker, job nằm chờ trong `jobs` và chỉ được xử lý khi worker hoạt động trở lại.

### Production với Supervisor

Tạo cấu hình `/etc/supervisor/conf.d/vinaclass-queue.conf` và thay `/var/www/vinaclass/server` bằng đường dẫn cài đặt thực tế:

```ini
[program:vinaclass-queue]
process_name=%(program_name)s_%(process_num)02d
directory=/var/www/vinaclass/server
command=/usr/bin/php artisan queue:work database --queue=default --sleep=1 --tries=3 --backoff=10 --timeout=30 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/supervisor/vinaclass-queue.log
stopwaitsecs=60
```

Nạp cấu hình và xác nhận worker đã chạy:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status vinaclass-queue:*
```

Sau mỗi lần triển khai mã mới, yêu cầu worker nạp lại ứng dụng:

```bash
php artisan queue:restart
```

Theo dõi job lỗi bằng `php artisan queue:failed`; sau khi xử lý nguyên nhân, có thể chạy `php artisan queue:retry all`. Worker xử lý auto-submit không thay thế cron scheduler: scheduler hiện chỉ chạy công việc dọn OTP/phiên hết hạn.

---

# 3. Migration Database

Chạy migration để tạo bảng:

```bash
php artisan migrate
```

Refresh lại toàn bộ migration (xóa bảng và tạo lại):

```bash
php artisan migrate:refresh
```

Refresh migration và chạy seed:

```bash
php artisan migrate:refresh --seed
```

Rollback migration gần nhất:

```bash
php artisan migrate:rollback
```

---

# 4. Chạy Seeder

Chạy toàn bộ seed:

```bash
php artisan db:seed
```

Chạy một seeder cụ thể:

```bash
php artisan db:seed --class=UserSeeder
```

## Khởi tạo tài khoản quản trị production

Trong môi trường production, `DatabaseSeeder` chỉ tạo dữ liệu vai trò, quyền và độ khó; tài khoản mẫu không được tạo. Sau khi cấu hình kết nối DB và chạy migration/seed, tạo tài khoản quản trị đầu tiên bằng lệnh tương tác:

```bash
php artisan migrate --seed
php artisan app:bootstrap-admin
```

Lệnh yêu cầu tên, username, email và mật khẩu được nhập trực tiếp; chỉ chạy được khi chưa có admin đang hoạt động.

---

# 5. Các lệnh Artisan cơ bản

Hiển thị danh sách các lệnh artisan:

```bash
php artisan list
```

Xem help của một lệnh:

```bash
php artisan help migrate
```

---

# 6. Các lệnh Dev thường dùng

## Tạo Model

```bash
php artisan make:model User
```

---

## Tạo Model + Migration

```bash
php artisan make:model User -m
```

---

## Tạo Model + Migration + Controller

```bash
php artisan make:model User -mc
```

---

## Tạo Model + Migration + Controller + Factory + Seeder

```bash
php artisan make:model User -mfsc
```

Các option phổ biến:

| Option | Ý nghĩa                  |
| ------ | ------------------------ |
| `-m`   | Tạo migration            |
| `-c`   | Tạo controller           |
| `-f`   | Tạo factory              |
| `-s`   | Tạo seeder               |
| `-r`   | Controller dạng resource |

Ví dụ:

```bash
php artisan make:model Product -mcr
```

Lệnh này sẽ tạo:

* Model `Product`
* Migration
* Resource Controller

---

# 7. Tạo Controller

Controller thường:

```bash
php artisan make:controller UserController
```

Resource Controller:

```bash
php artisan make:controller UserController --resource
```

---

# 8. Tạo Migration

```bash
php artisan make:migration create_users_table
```

Tạo migration cho bảng có sẵn:

```bash
php artisan make:migration add_phone_to_users_table
```

---

# 9. Tạo Seeder

```bash
php artisan make:seeder UserSeeder
```

---

# 10. Tạo Factory

```bash
php artisan make:factory UserFactory
```

---

# 11. Clear Cache

Clear config cache:

```bash
php artisan config:clear
```

Clear route cache:

```bash
php artisan route:clear
```

Clear toàn bộ cache:

```bash
php artisan optimize:clear
```

---

# 12. Kiểm tra Route

Hiển thị tất cả routes:

```bash
php artisan route:list
```
