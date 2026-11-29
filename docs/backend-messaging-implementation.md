# Giai đoạn 3.7 — Tin nhắn theo hồ sơ ứng tuyển

Trạng thái: phương án chờ duyệt. Khảo sát đọc trực tiếp xác nhận `db_job` dùng MariaDB 11.5.2, có 27 bảng và chưa có bảng hội thoại hay tin nhắn. Hai bảng đề xuất nâng tổng số bảng lên 29. Migration và chức năng chưa được triển khai.

## Hiện trạng và điểm tích hợp

- Candidate đã có route `candidate.messages`, liên kết Tin nhắn ở header và view `resources/views/Candidate/ca_pages/messages.blade.php` với trạng thái trống. Tận dụng view, header và layout này.
- Recruiter hiện có trang Thông báo. Thêm mục Tin nhắn vào sidebar Recruiter hiện tại, giữ giao diện Thông báo riêng. Dùng các thành phần Blade/Bootstrap chung cho hộp thư của hai vai trò.
- Thêm nút **Nhắn tin** vào hai trang chi tiết hồ sơ ứng tuyển. Dùng `applications.public_id` để nhận diện hồ sơ trên URL. `applications.id`, `users.id` và các khóa doanh nghiệp/tin liên quan là `BIGINT UNSIGNED`. `public_id` là UUID lưu dạng `CHAR(36)`.
- `ApplicationPolicy::view` cho phép Admin xem nghiệp vụ hồ sơ. ConversationPolicy sẽ giới hạn riêng quyền đọc tin nhắn cho hai bên của hội thoại đã xác thực.

## Schema và migration đề xuất

Một migration Laravel tạo `conversations` trước và `messages` sau. Cả hai dùng InnoDB, `utf8mb4` và thời gian `DATETIME(6)` theo UTC.

| Bảng | Cột | Kiểu và ràng buộc |
| --- | --- | --- |
| conversations | id | BIGINT UNSIGNED, PK, tự tăng |
| conversations | application_id | BIGINT UNSIGNED, bắt buộc, UNIQUE, FK → applications.id |
| conversations | recruiter_id | BIGINT UNSIGNED, bắt buộc, FK → users.id. Recruiter tham gia lúc tạo hội thoại |
| conversations | last_message_at | DATETIME(6), NULL trước tin đầu tiên |
| conversations | created_at, updated_at | DATETIME(6), bắt buộc |
| messages | id | BIGINT UNSIGNED, PK, tự tăng |
| messages | conversation_id | BIGINT UNSIGNED, bắt buộc, FK → conversations.id |
| messages | sender_id | BIGINT UNSIGNED, bắt buộc, FK → users.id |
| messages | client_message_id | CHAR(36) ASCII, collation ascii_bin, bắt buộc. UUID cho mỗi lần gửi mới |
| messages | content | VARCHAR(2000), utf8mb4, bắt buộc. CHECK `CHAR_LENGTH(TRIM(content)) BETWEEN 1 AND 2000` |
| messages | read_at | DATETIME(6), NULL cho đến khi đối phương đọc |
| messages | created_at, updated_at | DATETIME(6), bắt buộc |

Hai trường bổ sung cần duyệt cùng migration:

- `conversations.recruiter_id` ghi nhận người nhận ban đầu do backend xác định từ `application → job → company`. Candidate được xác định từ chính application. Nếu sau này thay người quản lý doanh nghiệp, Recruiter mới không tự nhận quyền xem cuộc trò chuyện cũ.
- `messages.client_message_id` giữ nguyên khi thử lại gửi cùng một tin. UNIQUE theo `(conversation_id, sender_id, client_message_id)` bảo vệ trước request trùng, kể cả khi mạng mất phản hồi sau lúc đã lưu.

Các khóa và index dự kiến:

| Bảng | Khóa hoặc index | Truy vấn phục vụ |
| --- | --- | --- |
| conversations | UNIQUE (application_id) | Một hội thoại cho mỗi lượt ứng tuyển. Tra cứu theo hồ sơ và kết hợp với danh sách hồ sơ Candidate |
| conversations | INDEX (recruiter_id, last_message_at, id) | Hộp thư Recruiter theo hoạt động gần nhất |
| messages | INDEX (conversation_id, id) | Lịch sử theo cursor trước ID và polling sau ID |
| messages | INDEX (conversation_id, sender_id, read_at, id) | Đếm và đánh dấu các tin chưa đọc từ đối phương tới ID đã hiển thị |
| messages | UNIQUE (conversation_id, sender_id, client_message_id) | Chống gửi trùng theo người gửi và cuộc trò chuyện |
| messages | INDEX (sender_id) | Hỗ trợ FK tới người gửi |

Sắp danh sách theo `last_message_at DESC, id DESC`. Các hội thoại chưa có tin nằm sau hội thoại đã trao đổi. FK dùng `ON DELETE RESTRICT ON UPDATE RESTRICT` thống nhất với bảng nghiệp vụ liên quan. Không bổ sung thao tác xóa hội thoại hoặc tin nhắn. Rollback chỉ gỡ hai bảng khi cả hai còn trống, theo thứ tự `messages`, `conversations`. Nếu đã có dữ liệu, quy trình triển khai sẽ cần phương án lưu giữ trước khi thay đổi schema. Vòng đời lưu trữ và ẩn danh khi vận hành thực tế sẽ được quyết định riêng.

```mermaid
erDiagram
    USERS ||--o{ APPLICATIONS : "ứng viên"
    APPLICATIONS ||--o| CONVERSATIONS : "hội thoại của lượt nộp"
    USERS ||--o{ CONVERSATIONS : "Recruiter tham gia"
    CONVERSATIONS ||--o{ MESSAGES : "lịch sử tin"
    USERS ||--o{ MESSAGES : "người gửi"

    CONVERSATIONS {
        bigint id PK
        bigint application_id FK,UK
        bigint recruiter_id FK
        datetime last_message_at
    }
    MESSAGES {
        bigint id PK
        bigint conversation_id FK
        bigint sender_id FK
        char client_message_id
        varchar content
        datetime read_at
    }
```

## Luồng gửi, đọc và kiểm tra quyền

1. Cho phép tạo hội thoại khi hồ sơ đang `applied`, `reviewing` hoặc `interview`, doanh nghiệp còn hoạt động và cả hai tài khoản đều hoạt động. Server tra đúng Candidate và Recruiter từ application, xác thực quyền rồi tạo hoặc lấy hội thoại trong transaction. UNIQUE bảo vệ khi hai bên cùng bấm **Nhắn tin**.
2. Khi hồ sơ đã kết thúc, hai bên hợp lệ vẫn xem được lịch sử dưới dạng chỉ đọc. Khi một bên bị khóa, bên còn lại có thể xem lịch sử nếu vẫn có quyền với hội thoại. Tạo và gửi yêu cầu cả hai bên hoạt động. Nếu doanh nghiệp bị khóa hoặc Recruiter quản lý đã đổi, chặn truy cập hội thoại đến khi quan hệ quyền hợp lệ trở lại. Trạng thái công khai của tin không quyết định quyền chat của hồ sơ đã nộp.
3. Mọi endpoint kiểm tra đăng nhập, quyền tham gia và quyền thao tác. Recruiter phải trùng với người tham gia đã ghi nhận và chủ sở hữu hiện tại của doanh nghiệp. Admin không có endpoint đọc nội dung. `sender_id` lấy từ session, thông tin đối phương lấy từ quan hệ nghiệp vụ. Endpoint ngoài phạm vi sở hữu trả 404.
4. Gửi tin dùng nội dung dạng văn bản, bỏ khoảng trắng thừa ở hai đầu và giới hạn 2.000 ký tự. Trong transaction, khóa hội thoại, đọc lại quyền, lưu tin và cập nhật `last_message_at`. Payload lặp có cùng UUID và nội dung trả bản ghi đã lưu, giữ nguyên thời gian hoạt động. Dùng lại UUID với nội dung khác trả 409 để tránh bỏ qua nội dung mới. Có CSRF và throttle, chẳng hạn 30 lượt gửi/phút mỗi tài khoản.
5. Lịch sử lấy theo ID trước mốc hiện tại, phân trang có giới hạn. Polling lấy tin mới sau ID đã nhận theo thứ tự tăng dần. Đánh dấu đã đọc qua POST tới ID cuối đã hiển thị, sau khi xác minh ID thuộc hội thoại. Chỉ cập nhật các tin từ đối phương chưa đọc tới mốc đó, tránh đánh dấu nhầm tin vừa đến. Tin đã có `read_at` giữ nguyên thời điểm đọc.
6. Fetch API tự gửi văn bản, giữ nội dung nhập khi lỗi và thử lại bằng UUID cũ. Dùng Blade escape và `textContent` ở JavaScript. Polling mỗi 3 giây khi mở hội thoại, tạm dừng khi ẩn tab và chỉ chạy một request mỗi lượt. Endpoint đếm chưa đọc trả số liệu theo quyền người đang đăng nhập để làm mới badge. Tin nhắn và lịch sử không dùng định danh người nhận do client cung cấp.

## File và routes dự kiến

- `Conversation`, `Message`, quan hệ với `Application` và `User`.
- `ConversationPolicy`, `MessageService`, `MessageController` và Form Request cho gửi tin.
- Route GET hộp thư ở `/ung-vien/tin-nhan` và `/nha-tuyen-dung/quan-ly/tin-nhan`. Bên dưới mỗi nhóm route theo vai trò có GET lịch sử, polling và số chưa đọc. POST từ application để mở hội thoại, POST gửi tin và POST đánh dấu đã đọc. Dùng chung service và controller trên hai nhóm.
- Blade hộp thư dùng lại layout Candidate và Recruiter. Thêm liên kết từ chi tiết application, hiển thị tên công việc theo JobVersion đã nộp, thông tin công khai cần thiết của đối phương và badge tin chưa đọc. JavaScript chat nằm trong file riêng.

## Kiểm thử và sử dụng

Chưa chạy kiểm thử chức năng ở bước khảo sát. Sau phê duyệt sẽ chạy trên MariaDB riêng theo năm nhóm: chống trùng hội thoại, lịch sử và thứ tự, quyền và tài khoản khóa, unread/CSRF/throttle/XSS, và kiểm tra polling cùng retry lỗi mạng trên trình duyệt. AI, Ollama, Queue, Matching và SMTP giữ luồng hiện tại.

Khi hoàn thành, hai vai trò mở **Nhắn tin** từ chi tiết hồ sơ đủ điều kiện hoặc tiếp tục cuộc trò chuyện ở trang **Tin nhắn**. Giai đoạn này hỗ trợ văn bản, lịch sử và trạng thái chưa đọc.
