<div class="scroll"><table class="{{ $showType ? 'stock-list-table' : 'stock-detail-table' }}">
    <thead><tr>
        @if($showType)<th>Loại thiết bị</th>@endif
        <th>Tủ / phòng</th>
        <th class="num{{ $showType ? ' col-extra' : '' }}">Tại vị trí</th>
        <th class="num col-ready">Sẵn sàng</th>
        <th class="num{{ $showType ? ' col-extra' : '' }}">Đang mượn</th>
        <th class="num{{ $showType ? ' col-extra' : '' }}">Bảo trì</th>
    </tr></thead>
    <tbody>
        @php $groups = $showType ? $rows : collect([$rows])->filter->isNotEmpty(); @endphp
        @forelse($groups as $group)
            @foreach($group as $row)
                <tr>
                    @if($showType && $loop->first)
                        <td rowspan="{{ $group->count() }}">
                            <a class="equip-name" href="/equipment/{{ $row->id }}">{{ $row->name }}</a>
                            <small class="equip-meta"><span class="code">{{ $row->code }}</span>@if($row->category) <span>{{ $row->category }}</span>@endif</small>
                        </td>
                    @endif
                    <td><span class="loc-name">{{ $row->location }}</span><small class="room-name">{{ $row->room }}</small></td>
                    <td class="num{{ $showType ? ' col-extra' : '' }}">{{ $row->on_site }}</td>
                    <td class="num col-ready">{{ $row->ready }}</td>
                    <td class="num{{ $showType ? ' col-extra' : '' }}">{{ $row->loaned }}</td>
                    <td class="num{{ $showType ? ' col-extra' : '' }}">{{ $row->maintenance }}</td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="{{ $showType ? 6 : 5 }}">Chưa có dữ liệu phù hợp.</td></tr>
        @endforelse
    </tbody>
    @if(!$showType && $rows->isNotEmpty())
        <tfoot><tr>
            <th>Tổng theo loại ({{ $rows->count() }} vị trí)</th>
            <th class="num">{{ $rows->sum('on_site') }}</th>
            <th class="num col-ready">{{ $rows->sum('ready') }}</th>
            <th class="num">{{ $rows->sum('loaned') }}</th>
            <th class="num">{{ $rows->sum('maintenance') }}</th>
        </tr></tfoot>
    @endif
</table></div>
