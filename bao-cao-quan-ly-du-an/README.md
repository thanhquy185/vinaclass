# Sườn báo cáo Quản lý dự án phần mềm - VinaClass

Biên dịch main.tex bằng XeLaTeX. Bố cục và trang bìa dựa trên bộ LaTeX báo cáo VinaSocial; nội dung quản lý dự án tham khảo báo cáo Goku do người dùng cung cấp và tài liệu VinaClass trong repository.

Đây là sườn để duyệt. Tên, cấp và thứ tự mục lục bám theo BaoCaoMauQLDA.pdf: Lời cảm ơn; sáu chương Giới thiệu chung, Tổng quan dự án, Tài liệu khởi tạo dự án, Kế hoạch quản lý dự án, Triển khai và kết quả, Đánh giá tổng kết; Phụ lục A về WBS; Tài liệu tham khảo. Các vị trí [Cần điền] là dữ liệu chưa được xác nhận: lớp học phần, phạm vi chốt, vai trò nhóm, định nghĩa/mẫu OOPM của học phần, lịch PERT/Gantt, đơn giá, ngân sách, điểm rủi ro và kết quả nghiệm thu. Không dùng số liệu, vai trò hay kết luận của báo cáo mẫu cho VinaClass.

Thứ tự bổ sung đề xuất: chốt phạm vi, rà PBS/TBS và lập từ điển WBS, phân công, ước lượng PERT/Gantt, chi phí, rủi ro, theo dõi và nghiệm thu. Hai sơ đồ PBS/TBS được sao chép từ outputs/; trước khi nộp cần đối chiếu chúng với phạm vi cuối cùng.

## Bảng dùng chung

Các bảng trong báo cáo dùng component tại components/tables.tex. Môi trường ReportTable dành cho bảng ngắn; ReportLongTable dành cho bảng có thể ngắt qua nhiều trang. Hai môi trường thống nhất cỡ chữ, khoảng cách ô, khoảng cách chú thích và tự đưa caption vào Danh sách bảng. Các loại cột L{chiều rộng}, C{chiều rộng} và R{chiều rộng} lần lượt căn trái, giữa và phải cho cột có xuống dòng.

Ví dụ: \begin{ReportTable}{Caption}{tab:nhan-label}{@{}L{4cm}C{2cm}L{8cm}@{}} ... \end{ReportTable}
