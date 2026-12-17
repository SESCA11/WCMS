@extends('layout')

@section('content')
<div class="d-flex justify-content-between align-items-end mb-4">
    <div><x-ui.page-heading eyebrow="PENGATURAN OPERASIONAL" title="Konfigurasi SLA" description="Durasi SLA ditetapkan berdasarkan priority. Ambang warning dapat disesuaikan." /></div>
</div>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form class="panel p-4" method="POST" action="{{ route('sla.update') }}" data-wcms-confirm="Simpan perubahan konfigurasi SLA?" data-wcms-confirm-title="Simpan konfigurasi" data-wcms-confirm-submit="Ya, Simpan">
    @csrf
    @method('PUT')
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Priority</th><th>Durasi SLA</th><th>Warning sebelum tenggat (jam)</th></tr></thead><tbody>
        @foreach(['Low','Medium','High','Critical'] as $priority)
            @php
                $rule = $rules->firstWhere('priority', $priority);
            @endphp
            <tr>
                @php $hours = \App\Models\SlaConfiguration::HOURS_BY_PRIORITY[$priority]; @endphp
                <td><strong>{{ $priority }}</strong><input type="hidden" name="rules[{{ $loop->index }}][priority]" value="{{ $priority }}"></td>
                <td>{{ $hours }} Jam ({{ (int) ($hours / 24) }} Hari)</td>
                <td><input class="form-control" type="number" min="0" max="8760" name="rules[{{ $loop->index }}][warning_hours]" value="{{ old('rules.'.$loop->index.'.warning_hours', $rule?->warning_hours ?? 4) }}" required></td>
            </tr>
        @endforeach
    </tbody></table></div>
    <button class="btn btn-primary">Simpan Konfigurasi</button>
</form>
@endsection
