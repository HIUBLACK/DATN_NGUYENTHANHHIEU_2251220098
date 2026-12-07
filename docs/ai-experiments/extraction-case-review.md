# Các trường hợp cần người đánh giá rà soát

Đây là quan sát kỹ thuật trên đầu ra thật, **không phải nhãn chuyên gia đã xác nhận** và không dùng để tính F1 chính thức.

## CV01 — completed nhưng có dấu hiệu bỏ sót

Đối chiếu `dataset/cv/CV01.txt`, `outputs/CV01-extracted.txt`, raw response và validated JSON:

- Bốn kỹ năng PHP/Laravel/MySQL/Git vẫn xuất hiện trong technical_skills.
- OCR có biến thể dấu “Kỹ nang”; evidence validation dùng đúng nguồn OCR thực tế, không tự sửa theo bản tác giả.
- professional_roles rỗng dù nguồn có Backend Laravel; professional_summary rỗng.
- work_experience chỉ giữ “Tối ưu truy vấn cơ sở dữ liệu”; nhiệm vụ API đặt hàng/xử lý giao dịch trong nguồn không được giữ đầy đủ ở nhóm này.
- Cùng câu tối ưu truy vấn xuất hiện cả work_experience và projects. Chuẩn hóa embedding loại trùng chính xác nhưng điều đó không chữa việc bỏ sót các nhiệm vụ khác.
- rejected_claim_count=3: cần xem raw response để phân biệt bịa nội dung, đổi cách viết hay trích dẫn không khớp. Không quy toàn bộ thành lỗi OCR hoặc toàn bộ thành model hallucination.

## JOB01 — bỏ sót dù JSON hợp lệ

- required_skills có bốn kỹ năng do mẫu yêu cầu.
- professional_roles/experience_requirements rỗng; nguồn có vai trò và khoảng 1–3 năm.
- responsibilities giữ hai câu về API thương mại điện tử và tính nhất quán đơn hàng, chưa giữ đầy đủ vế tối ưu MySQL.
- education_certifications có “Tốt nghiệp đại học”; không đưa nhóm này vào embedding.
- rejected_claim_count=7. Trạng thái hợp lệ chỉ phản ánh JSON/evidence của phần còn lại, không phản ánh coverage toàn nguồn.

## Rủi ro diễn giải

Điểm kỹ năng thấp có thể do model/OCR bỏ sót bằng chứng, không chứng minh ứng viên thiếu năng lực. Điểm ngữ nghĩa cũng chịu ảnh hưởng của nội dung bị mất. Không dùng 20/20 completed làm tuyên bố “100% chính xác”. Không dùng các ví dụ này kết luận AI tốt hơn/kém hơn keyword khi nhãn relevance chưa được chuyên gia duyệt.

Screening không được kích hoạt trong phép đo. Source production hiện đã có cơ chế tự từ chối theo cấu hình ở giai đoạn trước; 3.9 không sửa nghiệp vụ đó. Khi báo cáo rủi ro cần nêu rõ khác biệt giữa phần mềm thực tế và quyết định không bật Screening trong thí nghiệm.
