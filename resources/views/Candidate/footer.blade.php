<footer class="site-footer candidate-footer">
    <a class="smoothscroll scroll-top" href="#top" aria-label="Về đầu trang">
        <span class="icon-keyboard_arrow_up" aria-hidden="true"></span>
    </a>
    <div class="container">
        <div class="row mb-4">
            <div class="col-md-4 mb-4 mb-md-0">
                <a href="{{ route('home') }}" class="footer-brand" aria-label="VIEJOB — Trang chủ">
                    <img src="{{ asset('jobboard/images/viejob-logo.png') }}" alt="VIEJOB" width="160">
                </a>
                <p class="footer-description">Tìm kiếm và đề xuất việc làm phù hợp với bạn.</p>
            </div>
            <div class="col-6 col-md-2">
                <h3>Khám phá</h3>
                <ul class="list-unstyled">
                    <li><a href="{{ route('jobs') }}">Việc làm</a></li>
                    <li><a href="{{ route('companies') }}">Công ty</a></li>
                    <li><a href="{{ route('about') }}">Giới thiệu</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-3">
                <h3>Tài khoản</h3>
                <ul class="list-unstyled">
                    <li><a href="{{ route('candidate.resumes') }}">Quản lý CV</a></li>
                    <li><a href="{{ route('employer') }}">Nhà tuyển dụng</a></li>
                    <li><a href="{{ route('register') }}">Đăng ký</a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h3>Kết nối</h3>
                <div class="footer-social">
                    <a href="{{ route('jobs') }}" aria-label="Facebook"><span class="icon-facebook" aria-hidden="true"></span></a>
                    <a href="{{ route('jobs') }}" aria-label="Twitter"><span class="icon-twitter" aria-hidden="true"></span></a>
                    <a href="{{ route('jobs') }}" aria-label="Instagram"><span class="icon-instagram" aria-hidden="true"></span></a>
                    <a href="{{ route('jobs') }}" aria-label="LinkedIn"><span class="icon-linkedin" aria-hidden="true"></span></a>
                </div>
            </div>
        </div>
        <p class="copyright mb-0 text-center">© {{ date('Y') }} VIEJOB. Mọi quyền được bảo lưu.</p>
    </div>
</footer>
