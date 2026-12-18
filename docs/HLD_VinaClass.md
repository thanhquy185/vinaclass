# Sơ đồ kiến trúc tổng thể (HLD) — VinaClass

Sơ đồ dưới đây mô tả các thành phần chính và đường đi của dữ liệu dựa trên mã nguồn cùng cấu hình trong repository, cập nhật ngày 08/12/2026.

```mermaid
flowchart LR
  subgraph UserSide[Người dùng]
    Admin[Quản trị viên]
    Teacher[Giảng viên]
    Student[Sinh viên]
  end

  subgraph Client[Client tier]
    SPA["Trình duyệt · React 19 + TypeScript SPA<br/>Auth/RBAC · Lớp học · Ngân hàng câu hỏi<br/>Đề thi/phòng thi · Dashboard/báo cáo"]
    ClientState["TanStack Query · Zustand<br/>Axios API client"]
    WebHost["Vercel static hosting<br/>SPA rewrite"]
    SPA --> ClientState
    WebHost -. "phục vụ HTML / JS / CSS" .-> SPA
  end

  Admin --> SPA
  Teacher --> SPA
  Student --> SPA

  subgraph Backend[Backend tier · PHP / Laravel]
    API["REST API · JSON<br/>/api/*"]
    Guard["Middleware bảo vệ<br/>JWT · auth.session · account.active<br/>RBAC permission theo action"]
    Controller["Controllers<br/>Form Request validation"]
    Domain["Domain services<br/>Auth & identity · RBAC<br/>Lớp học · Câu hỏi · Đề thi<br/>Làm bài · Chấm điểm · Thông báo"]
    ORM["Eloquent ORM / data access"]
    API --> Guard --> Controller --> Domain --> ORM

    Worker["Database queue worker<br/>SubmitTestJob · tự nộp bài đến hạn"]
    Scheduler["Laravel Scheduler<br/>dọn OTP / phiên hết hạn hằng ngày"]
  end

  ClientState <-->|"HTTPS · REST/JSON<br/>JWT bearer + refresh cookie"| API

  subgraph Data[Persistence tier]
    DB[("MySQL<br/>người dùng · phân quyền · lớp học<br/>ngân hàng câu hỏi · đề thi · bài làm<br/>auth_sessions · jobs · failed_jobs")]
    Files["Local filesystem<br/>storage/app · storage/app/public<br/>ảnh · avatar · học liệu"]
  end

  ORM <-->|"đọc / ghi dữ liệu"| DB
  Worker <-->|"lấy job / cập nhật bài thi"| DB
  Scheduler -->|"xóa dữ liệu hết hạn"| DB
  Domain <-->|"đọc / ghi tệp"| Files

  subgraph External[Tích hợp bên ngoài]
    Google["Google OAuth 2.0"]
    SMTP["Nhà cung cấp SMTP<br/>gửi OTP / email"]
  end

  Domain <-->|"OAuth redirect / callback"| Google
  Domain -->|"gửi email"| SMTP

  classDef actor fill:#f5f3ff,stroke:#7c3aed,color:#27144d
  classDef client fill:#eaf4ff,stroke:#2583d8,color:#12314b
  classDef server fill:#eaf8f0,stroke:#26965e,color:#123c28
  classDef data fill:#fff5e8,stroke:#d98216,color:#51320b
  classDef external fill:#fff0f1,stroke:#d94b5d,color:#511c24
  class Admin,Teacher,Student actor
  class SPA,ClientState,WebHost client
  class API,Guard,Controller,Domain,ORM,Worker,Scheduler server
  class DB,Files data
  class Google,SMTP external
```

## Luồng chính

1. Quản trị viên, giảng viên và sinh viên thao tác trên React SPA. Client gọi API bằng HTTPS/JSON; access token được gửi dạng Bearer, refresh token đi qua cookie.
2. Laravel kiểm tra JWT, phiên đăng nhập, trạng thái tài khoản và quyền theo hành động trước khi controller xác thực dữ liệu và gọi domain service.
3. Eloquent đọc/ghi dữ liệu nghiệp vụ và hàng đợi database trên MySQL. Worker xử lý job tự nộp bài; scheduler dọn OTP và phiên cũ.
4. Tệp tải lên mặc định đi vào local filesystem. Google OAuth và SMTP được gọi từ backend theo cấu hình môi trường.

## Phân hệ nghiệp vụ thể hiện trong HLD

| Phân hệ | Năng lực chính |
| --- | --- |
| **Định danh & phân quyền** | Email/password, xác thực OTP, Google OAuth, JWT, quản lý phiên, RBAC v2 và quyền ghi đè theo người dùng. |
| **Lớp học & học liệu** | Lớp học phần, phân công môn/giảng viên, mã mời, danh sách lớp, import/export roster bằng Excel, bảng tin và tài liệu theo chương. |
| **Ngân hàng câu hỏi & ra đề** | Câu hỏi KaTeX và hình ảnh, kho riêng/chung, sinh đề theo ma trận chương × độ khó, giao đề và xáo trộn câu/đáp án. |
| **Thi trực tuyến & kết quả** | Deadline máy chủ, tự lưu đáp án, giám sát/log chuyển tab, tự nộp bài qua queue, chấm điểm tự động, xem kết quả, thống kê và Excel gradebook. |

## Ghi chú cấu hình

- Frontend có cấu hình SPA rewrite cho Vercel tại `client/vercel.json`; URL API lấy từ `VITE_API_URL`.
- Backend có cấu hình chạy PHP/Laravel qua Nixpacks tại `server/nixpacks.toml`; thông tin kết nối MySQL được lấy từ biến môi trường.
- Giá trị mặc định của Laravel hiện tại là `QUEUE_CONNECTION=database`, `CACHE_DRIVER=file`, `SESSION_DRIVER=file` và `FILESYSTEM_DISK=local`. Queue worker cần được chạy riêng để job tự nộp bài được xử lý.
- README có nhắc Redis, nhưng cấu hình mặc định chưa dùng Redis cho cache, session hay queue. Vì vậy sơ đồ chỉ thể hiện MySQL queue và local filesystem; Redis cần được cấu hình rõ trước khi xem là thành phần triển khai đang hoạt động.
