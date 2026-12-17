@props(['periodKey', 'fromDate', 'toDate', 'periodLabel', 'extended' => false])
<form class="wcms-period-filter" method="get" action="{{ route('dashboard') }}">
    <div class="wcms-period-fields">
        <label for="dashboard-period">Periode
            <select class="form-select" name="period" id="dashboard-period">
                @foreach(['1'=>'Hari ini','7'=>'7 hari terakhir','30'=>'30 hari terakhir'] as $key=>$label)<option value="{{ $key }}" @selected((string)$periodKey===(string)$key)>{{ $label }}</option>@endforeach
                @if($extended)<option value="90" @selected($periodKey==='90')>90 hari terakhir</option>@endif
                @foreach(['month'=>'Bulan ini','previous'=>'Bulan sebelumnya','custom'=>'Rentang tanggal'] as $key=>$label)<option value="{{ $key }}" @selected($periodKey===$key)>{{ $label }}</option>@endforeach
            </select>
        </label>
        <label for="dashboard-from">Dari<input class="form-control" id="dashboard-from" type="date" name="from" value="{{ $periodKey==='custom' ? $fromDate : '' }}"></label>
        <label for="dashboard-to">Sampai<input class="form-control" id="dashboard-to" type="date" name="to" value="{{ $periodKey==='custom' ? $toDate : '' }}"></label>
        <div class="wcms-period-actions">
            <button class="btn btn-primary" type="submit">Terapkan</button>
            <a class="btn btn-outline-secondary" href="{{ route('dashboard') }}">Reset</a>
            <a class="btn btn-outline-primary" href="{{ route('dashboard.export', request()->query()) }}"><i class="bi bi-download" aria-hidden="true"></i>Export Excel</a>
            <button class="btn btn-outline-secondary" type="submit" title="Refresh data" aria-label="Refresh data"><i class="bi bi-arrow-repeat" aria-hidden="true"></i></button>
        </div>
    </div>
    <div class="wcms-period-note"><strong>{{ $periodLabel }}</strong><span>Data diperbarui {{ now()->format('d M Y, H:i') }}</span></div>
</form>
