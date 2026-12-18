# Kiểm thử rủi ro VinaClass

Bộ test dùng API Laravel và MySQL trong một môi trường Docker tạo riêng từ image `vinaclass-backend:local`. Dữ liệu là tài khoản, lớp và đề thi mẫu. Script không đọc `server/.env` hay kết nối DB của ứng dụng demo hiện có.

## Chạy trên máy này

Trong Terminal tại thư mục gốc `vinaclass`:

```bash
cd outputs/test_case_rui_ro/postman
```

Nếu chưa có môi trường thử, chạy `python3 qa.py start`. Lệnh tạo một cặp container QA và sinh `VinaClass_RuiRo.postman_collection.json`, đã có URL, tài khoản mẫu và ID dữ liệu thử. Khi chưa có image `vinaclass-backend:local`, từ thư mục gốc dự án build bằng `docker compose --env-file server/.env build backend`.

1. Trong Postman Desktop, import `VinaClass_RuiRo.postman_collection.json`.
2. Để **No environment**. Mở collection **VinaClass – Kiểm thử rủi ro (QA sẵn)**. Biến được cài ở tab **Variables** của collection.
3. Chọn **Run collection** để chạy toàn bộ. Nếu chỉ demo phân quyền, chạy thư mục **00 Đăng nhập** rồi **R05 Phân quyền roster**. Hai tài khoản GV có cùng vai trò và quyền chức năng. So sánh kết quả `200` ở lớp phụ trách với `403` ở lớp người khác.
4. Khi kết thúc, lệnh `python3 qa.py stop` dọn container, DB và collection được sinh cho lượt QA. Khi start lại, import collection mới vì cổng và mật khẩu mẫu sẽ đổi.

Có thể chạy cùng collection từ Terminal nếu đã có Node.js:

```bash
npx --yes newman@6.2.1 run VinaClass_RuiRo.postman_collection.json --bail
```

## Phạm vi từng nhóm

| Mã | Cách chạy | Kiểm tra |
|---|---|---|
| R02-01 | `python3 qa.py load --clients 5` | Bắt đầu và lưu theo từng SV, đồng bộ thời điểm gửi nộp, kiểm mã HTTP, điểm và số lượt đã nộp trong MySQL. |
| R02-02 | `python3 qa.py load --clients 100` | Như R02-01 với 100 SV mẫu. Chạy được 2–100 người. Output ghi số lượt thành công và p95 của request nộp. |
| R03-01/02 | Postman, thư mục R03 | Lưu rồi mở lại cùng lượt. Gửi một đáp án không hợp lệ để kiểm lỗi ghi giữ nguyên dữ liệu cũ, sau đó gửi hợp lệ và đọc lại. |
| R03-03 | Postman và `python3 qa.py deadline-check` | Postman kiểm từ chối lưu khi quá hạn và chốt bài khi mở lại. Lệnh riêng chạy queue worker với lượt đã quá hạn và xác nhận worker chấm từ đáp án đã lưu. |
| R05-01/02/03 | Postman, thư mục R05 | GV A đọc roster lớp mình. GV B bị chặn đọc/thêm ở lớp A. Đọc lại bằng GV A để đối chiếu thành viên. |
| R06-01/02 | `python3 qa.py restore-check` | Dump DB QA, restore vào DB phụ trong container QA, so sánh toàn bộ dòng ở năm bảng, rollback một migration và chạy lại trên bản sao. |
| R11-01/02 | Postman, hai thư mục R11 và R03 ở giữa | Admin tạo lớp và ghi danh, GV giao đề, SV lưu/nộp, GV so điểm cả lớp. Thử ghi đè sau nộp để kiểm hồi quy. |

Để thử mất mạng thật trên giao diện, dùng một lượt thi chưa nộp. Bật **DevTools → Network → Offline** sau khi đáp án B đã lưu, đổi sang C, rồi bật Online và mở lại lượt. Kiểm tra trạng thái lưu và đối chiếu đáp án server trả. Ca `422` trong collection kiểm lỗi ghi phía API. Thao tác trình duyệt kiểm riêng việc mất kết nối.

Nếu cần mở FE ghép với backend kiểm thử, lấy giá trị `apiUrl` ở tab **Variables**. Từ thư mục `client`, chạy Vite trên cổng 5173 còn trống với biến `VITE_API_URL` bằng giá trị này. Đăng nhập bằng `studentLogin` và `demoPassword` của collection. Tạo một đề/lượt mới cho ca offline trước khi trình diễn.

## Kết quả đã đối chiếu

- Newman trên image backend từ commit `fe668cd` đạt 27 request và 70 assertions.
- R02 trên máy demo ghi nhận 5/5 và 100/100 lượt nộp đúng điểm. Lượt 100 người có p95 nộp khoảng 559 ms trong lần đo này. Dùng số liệu theo môi trường và tiêu chí đã thống nhất khi báo cáo nghiệm thu.
- R03-03 worker đã tự chốt và chấm 10 điểm cho đáp án đã lưu.
- R06 khôi phục dữ liệu và chạy lại migration cuối thành công trên DB bản sao. Đối chiếu đủ các dòng ở `course_groups`, `course_group_students`, `exams`, `exam_attempts` và `exam_attempt_answers`.

