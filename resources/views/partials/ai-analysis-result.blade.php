<div class="row">
    @foreach ($sections as $key => $label)
        <section class="col-12 mb-3">
            <h4 class="h6 fw-bold">{{ $label }}</h4>
            @if (! empty($result[$key]))
                <ul class="mb-0 pl-3 ps-3">
                    @foreach ($result[$key] as $item)
                        <li class="mb-2 text-break">
                            <span>{{ $item['name'] ?? $item['text'] }}</span>
                            @if (! empty($item['evidence']))
                                <details class="small text-muted mt-1">
                                    <summary>Xem trích dẫn gốc</summary>
                                    <blockquote class="border-start border-left pl-3 ps-3 mt-2 mb-0 text-break">{{ $item['evidence'] }}</blockquote>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="small text-muted mb-0">Chưa có thông tin được trích xuất.</p>
            @endif
        </section>
    @endforeach
</div>
