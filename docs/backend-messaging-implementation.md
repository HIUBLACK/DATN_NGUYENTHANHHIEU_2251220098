# Giai đoạn 3.7 — Tin nhắn theo hồ sơ ứng tuyển

Đã triển khai nhắn tin hai chiều Candidate và Recruiter trên MariaDB 11.5.2. Migration `2026_11_29_140000_create_messaging_tables.php` đã được kiểm thử trên database riêng và áp dụng vào `db_job`. Kiểm tra sau migration xác nhận 29 bảng, bốn FK mới dùng RESTRICT, hai bảng mới trống và số tài khoản, hồ sơ ứng tuyển được giữ nguyên.

## Hiện trạng và điểm tích hợp

- Candidate dùng route `candidate.messages`, liên kết Tin nhắn và layout sẵn có. Recruiter có mục Tin nhắn trong sidebar. Hai hộp thư dùng chung phần nội dung Blade và giữ bố cục riêng của từng vai trò.
- Thêm nút **Nhắn tin** vào hai trang chi tiết hồ sơ ứng tuyển. Dùng `applications.public_id` để nhận diện hồ sơ trên URL. `applications.id`, `users.id` và các khóa doanh nghiệp/tin liên quan là `BIGINT UNSIGNED`. `public_id` là UUID lưu dạng `CHAR(36)`.
- `ApplicationPolicy::view` cho phép Admin xem nghiệp vụ hồ sơ. ConversationPolicy sẽ giới hạn riêng quyền đọc tin nhắn cho hai bên của hội thoại đã xác thực.

## Schema và migration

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

Hai trường bổ sung đã duyệt:

- `conversations.recruiter_id` ghi nhận người nhận ban đầu do backend xác định từ `application → job → company`. Candidate được xác định từ chính application. Nếu sau này thay người quản lý doanh nghiệp, Recruiter mới không tự nhận quyền xem cuộc trò chuyện cũ.
- `messages.client_message_id` giữ nguyên khi thử lại gửi cùng một tin. UNIQUE theo `(conversation_id, sender_id, client_message_id)` bảo vệ trước request trùng, kể cả khi mạng mất phản hồi sau lúc đã lưu.

Các khóa và index:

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

## File và routes

- `app/Models/Conversation.php`, `Message.php` và quan hệ `Application::conversation()`.
- `app/Policies/ConversationPolicy.php`, `app/Services/MessageService.php`, `app/Http/Controllers/MessageController.php` và `SendMessageRequest.php`.
- `routes/messaging.php` đăng ký cùng nhóm endpoint bên dưới `/ung-vien/tin-nhan` và `/nha-tuyen-dung/quan-ly/tin-nhan`. Hai nhóm giữ middleware theo vai trò.
- `resources/views/shared/messaging-inbox.blade.php` và `messaging-start.blade.php` dùng chung. Hai layout nối `public/js/messaging.js` và CSS hộp thư. Thông tin hiển thị gồm tên đối phương và công việc theo JobVersion đã nộp.

| Phương thức | Đường dẫn tương đối bên dưới mỗi hộp thư |
| --- | --- |
| GET | `/` hoặc `/?conversation={id}` mở hộp thư hoặc chọn hội thoại |
| POST | `/tu-ho-so/{application-public-id}` mở hội thoại từ hồ sơ |
| GET | `/{id}/lich-su?before_id={cursor}` lấy tin cũ |
| GET | `/{id}/moi?after_id={cursor}` lấy tin mới |
| POST | `/{id}/gui` gửi nội dung và UUID |
| POST | `/{id}/da-doc` đánh dấu đọc tới `through_id` |
| GET | `/chua-doc` đếm tin chưa đọc |

Hộp thư phân trang 15 hội thoại, lịch sử và polling lấy tối đa 30 tin mỗi lượt. Giới hạn mỗi tài khoản là 15 lượt mở hội thoại, 30 lượt gửi và 90 lượt đọc/polling mỗi phút. Quyền gửi được kiểm tra lại trong transaction.

## Kiểm thử và sử dụng

`php tests/Database/models.php --auth --messaging` đạt **20 test, 321 assertions** trên MariaDB riêng. Bộ kiểm thử gồm 5 ca nhắn tin mới và hồi quy hồ sơ ứng tuyển, phân quyền. Các ca mới kiểm tra chống trùng, hai phía truy cập, thứ tự và cursor, tài khoản khóa và thay người quản lý, đọc tới đúng ID, escape Blade, throttle và thử lại cùng UUID.

`node tests/messaging-browser.cjs` đạt trên Edge headless với máy chủ HTTP giả lập cục bộ. Ca kiểm tra dùng JavaScript thực tế để kiểm chứng cursor, tạm dừng khi ẩn tab, giữ nội dung nhập, chống XSS, gửi CSRF, đánh dấu đọc, gửi thất bại rồi thử lại cùng UUID và hiển thị một bản tin. Hai endpoint Laravel và trình duyệt được kiểm thử riêng.

Hai vai trò mở **Nhắn tin** từ chi tiết hồ sơ đủ điều kiện hoặc tiếp tục cuộc trò chuyện ở trang **Tin nhắn**. Khi mở hội thoại, tin mới được lấy mỗi ba giây và badge được cập nhật. Hộp thư tải lại khi chuyển sang hội thoại khác. UUID thử lại được giữ trong trang hiện tại. Giai đoạn này hỗ trợ văn bản, lịch sử và trạng thái chưa đọc.
