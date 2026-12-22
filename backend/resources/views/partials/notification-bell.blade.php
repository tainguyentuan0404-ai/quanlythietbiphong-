@php $bell = \App\Support\WebNotifier::bell((int) auth()->id()); @endphp
<details class="notice-bell" data-notice-bell>
    <summary aria-label="Thông báo{{ $bell['unread'] > 0 ? ', '.$bell['unread'].' chưa đọc' : '' }}">
        @include('partials.icon', ['name' => 'bell', 'size' => 18])
        @if($bell['unread'] > 0)<span class="notice-count" aria-hidden="true">{{ $bell['unread'] > 99 ? '99+' : $bell['unread'] }}</span>@endif
    </summary>
    <div class="notice-panel">
        <div class="notice-panel-head">
            <strong>Thông báo</strong>
            @if($bell['unread'] > 0)<form method="post" action="{{ route('notifications.read-all') }}">@csrf<button type="submit">Đọc hết</button></form>@endif
        </div>
        @if($bell['items']->isEmpty())
            <p class="notice-empty">Chưa có thông báo</p>
        @else
            <ul>
                @foreach($bell['items'] as $notice)
                    <li><a @class(['is-unread' => $notice->read_at === null]) href="{{ route('notifications.open', $notice->id) }}">
                        <strong>{{ $notice->title }}</strong>
                        @if($notice->body)<span>{{ $notice->body }}</span>@endif
                        <time>{{ \App\Support\LocalTime::format($notice->created_at) }}</time>
                    </a></li>
                @endforeach
            </ul>
        @endif
    </div>
</details>
